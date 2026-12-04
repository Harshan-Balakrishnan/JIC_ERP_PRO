<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_once __DIR__ . '/../../app/helpers/inventory.php';
require_once __DIR__ . '/../../app/middleware/auth.php';

require_method('POST');
$user = require_permission($pdo, 'inventory.transfer');
verify_csrf();
$p = request_payload();
$stockId = (int)($p['stock_id'] ?? 0);
$qty = (int)($p['qty'] ?? 0);
$sourceType = (string)($p['source_type'] ?? 'factory');
$sourceId = (int)($p['source_id'] ?? 0);
$destType = (string)($p['destination_type'] ?? 'branch');
$destId = (int)($p['destination_id'] ?? 0);
$businessDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($p['business_date'] ?? '')) ? (string)$p['business_date'] : date('Y-m-d');
$note = trim((string)($p['note'] ?? 'Stock transfer'));
$validTypes = ['factory','branch','van'];
if ($stockId <= 0 || $qty <= 0 || !in_array($sourceType, $validTypes, true) || !in_array($destType, $validTypes, true)) {
    json_response(['status'=>'error','message'=>'Invalid transfer request.'], 422);
}
if ($sourceType === $destType && $sourceId === $destId) json_response(['status'=>'error','message'=>'Source and destination cannot be the same.'], 422);

try {
    $pdo->beginTransaction();
    // All stock movement paths lock the product row before location balances.
    // This matches POS/online-order lock order and avoids stock/location lock inversion.
    $stockLock = $pdo->prepare('SELECT id FROM stock WHERE id=? AND deleted_at IS NULL FOR UPDATE');
    $stockLock->execute([$stockId]);
    if (!$stockLock->fetchColumn()) throw new RuntimeException('Product not found.');

    // Lock both physical locations in a stable order to reduce transfer deadlocks.
    $lockTargets = [
        ['type' => $sourceType, 'id' => $sourceId],
        ['type' => $destType, 'id' => $destId],
    ];
    usort($lockTargets, static fn(array $a, array $b): int => [$a['type'], $a['id']] <=> [$b['type'], $b['id']]);
    $lockedBalances = [];
    foreach ($lockTargets as $target) {
        $key = $target['type'] . ':' . $target['id'];
        $lockedBalances[$key] = lock_location_stock($pdo, $target['type'], $target['id'], $stockId, $businessDate);
    }
    $sourceBalance = $lockedBalances[$sourceType . ':' . $sourceId];
    if ($sourceBalance < $qty) throw new RuntimeException('Insufficient stock at source location.');
    $afterSource = add_location_stock($pdo, $sourceType, $sourceId, $stockId, -$qty, $businessDate);
    $afterDest = add_location_stock($pdo, $destType, $destId, $stockId, $qty, $businessDate);

    $transferNo = 'TRF-' . date('Ymd-His') . '-' . random_int(100, 999);
    $referenceId = (int)(date('YmdHis') . random_int(10, 99));

    insert_stock_movement($pdo, [
        'stock_id'=>$stockId,'branch_id'=>$sourceType==='branch'?$sourceId:null,'location_type'=>$sourceType,'location_id'=>$sourceType==='factory'?null:$sourceId,
        'movement_type'=>'transfer_out','qty_change'=>-$qty,'balance_after'=>$afterSource,'reference_type'=>'stock_transfer','reference_id'=>$referenceId,
        'source_location_type'=>$sourceType,'source_location_id'=>$sourceType==='factory'?null:$sourceId,'destination_location_type'=>$destType,'destination_location_id'=>$destType==='factory'?null:$destId,
        'note'=>$transferNo . ' - ' . substr($note,0,200),'created_by'=>(int)$user['id']
    ]);
    insert_stock_movement($pdo, [
        'stock_id'=>$stockId,'branch_id'=>$destType==='branch'?$destId:null,'location_type'=>$destType,'location_id'=>$destType==='factory'?null:$destId,
        'movement_type'=>'transfer_in','qty_change'=>$qty,'balance_after'=>$afterDest,'reference_type'=>'stock_transfer','reference_id'=>$referenceId,
        'source_location_type'=>$sourceType,'source_location_id'=>$sourceType==='factory'?null:$sourceId,'destination_location_type'=>$destType,'destination_location_id'=>$destType==='factory'?null:$destId,
        'note'=>$transferNo . ' - ' . substr($note,0,200),'created_by'=>(int)$user['id']
    ]);
    log_activity($pdo, (int)$user['id'], 'stock_transferred', "{$transferNo}: {$qty} item(s) from {$sourceType} to {$destType}", 'stock', $stockId);
    $pdo->commit();
    json_response(['status'=>'success','message'=>'Stock transfer completed with ledger trace.','transfer_no'=>$transferNo]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (str_contains(strtolower($e->getMessage()), 'stock')) create_system_alert($pdo, 'negative_stock_attempt', 'critical', 'Transfer blocked', $e->getMessage(), null, 'stock', $stockId > 0 ? $stockId : null, (int)$user['id']);
    json_response(['status'=>'error','message'=>$e->getMessage()], 400);
}
