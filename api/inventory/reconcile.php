<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/inventory.php';
require_once __DIR__ . '/../../app/middleware/auth.php';

require_method('POST');
$user = require_permission($pdo, 'inventory.adjust');
verify_csrf();
$p = request_payload();
$locationType = (string)($p['location_type'] ?? 'factory');
$locationId = (int)($p['location_id'] ?? 0);
$businessDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($p['business_date'] ?? '')) ? (string)$p['business_date'] : date('Y-m-d');
$items = $p['items'] ?? [];
$notes = trim((string)($p['notes'] ?? 'Physical stock reconciliation'));
if (!in_array($locationType, ['factory','branch','van'], true) || !is_array($items) || !$items) {
    json_response(['status'=>'error','message'=>'Invalid reconciliation request.'], 422);
}

try {
    $pdo->beginTransaction();
    validate_inventory_location($pdo, $locationType, $locationId);
    $recNo = 'REC-' . date('Ymd-His') . '-' . random_int(100,999);
    $recStmt = $pdo->prepare('INSERT INTO inventory_reconciliations (reconciliation_no, location_type, location_id, status, notes, created_by, approved_by, approved_at, posted_at) VALUES (?,?,?,"posted",?,?,?,NOW(),NOW())');
    $recStmt->execute([$recNo, $locationType, $locationType === 'factory' ? null : $locationId, substr($notes,0,255), (int)$user['id'], (int)$user['id']]);
    $recId = (int)$pdo->lastInsertId();
    $lineStmt = $pdo->prepare('INSERT INTO inventory_reconciliation_items (reconciliation_id, stock_id, system_qty, counted_qty, variance_qty, reason) VALUES (?,?,?,?,?,?)');
    usort($items, static fn(array $a, array $b): int => (int)($a['stock_id'] ?? 0) <=> (int)($b['stock_id'] ?? 0));
    foreach ($items as $row) {
        $stockId = (int)($row['stock_id'] ?? 0);
        $counted = (int)($row['counted_qty'] ?? -1);
        $lineNote = trim((string)($row['note'] ?? ($row['reason'] ?? '')));
        if ($stockId <= 0 || $counted < 0) throw new RuntimeException('Invalid counted quantity.');
        $system = lock_location_stock($pdo, $locationType, $locationId, $stockId, $businessDate);
        $variance = $counted - $system;
        set_location_stock($pdo, $locationType, $locationId, $stockId, $counted, $businessDate);
        $lineStmt->execute([$recId, $stockId, $system, $counted, $variance, substr($lineNote, 0, 255)]);
        if ($variance !== 0) {
            insert_stock_movement($pdo, [
                'stock_id'=>$stockId,'branch_id'=>$locationType==='branch'?$locationId:null,'location_type'=>$locationType,'location_id'=>$locationType==='factory'?null:$locationId,
                'movement_type'=>'adjustment','qty_change'=>$variance,'balance_after'=>$counted,'reference_type'=>'inventory_reconciliation','reference_id'=>$recId,
                'note'=>'Reconciliation variance: '.$variance,'created_by'=>(int)$user['id']
            ]);
        }
    }
    log_activity($pdo, (int)$user['id'], 'inventory_reconciled', $recNo . ' posted', 'inventory_reconciliation', $recId);
    $pdo->commit();
    json_response(['status'=>'success','message'=>'Inventory reconciliation posted.','reconciliation_no'=>$recNo,'reconciliation_id'=>$recId]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_response(['status'=>'error','message'=>$e->getMessage()], 400);
}
