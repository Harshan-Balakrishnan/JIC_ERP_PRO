<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/accounting.php';
require_once __DIR__ . '/../../app/helpers/inventory.php';
require_once __DIR__ . '/../../app/helpers/control_monitoring.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_once __DIR__ . '/../../app/middleware/auth.php';

require_method('POST');
$user = require_permission($pdo, 'pos.create_sale');
verify_csrf();
$payload = request_payload();
$saleId = (int)($payload['sale_id'] ?? 0);
$returnItems = $payload['items'] ?? [];
$reason = trim((string)($payload['reason'] ?? 'Sale return'));
if ($saleId <= 0 || !is_array($returnItems) || !$returnItems) json_response(['status'=>'error','message'=>'Invalid return request.'], 422);

try {
    $pdo->beginTransaction();
    $saleStmt = $pdo->prepare('SELECT * FROM sales WHERE id=? AND deleted_at IS NULL FOR UPDATE');
    $saleStmt->execute([$saleId]);
    $sale = $saleStmt->fetch();
    if (!$sale || !in_array($sale['sale_status'], ['completed','returned'], true)) throw new RuntimeException('Sale cannot be returned.');

    $refundTotal = 0.0; $cogs = 0.0;
    // Stable input order reduces deadlocks when concurrent returns contain multiple lines.
    usort($returnItems, static fn(array $a, array $b): int => (int)($a['sale_item_id'] ?? 0) <=> (int)($b['sale_item_id'] ?? 0));
    foreach ($returnItems as $r) {
        $itemId = (int)($r['sale_item_id'] ?? 0);
        $qty = (int)($r['qty'] ?? 0);
        if ($itemId <= 0 || $qty <= 0) throw new RuntimeException('Invalid return quantity.');
        $itemStmt = $pdo->prepare('SELECT * FROM sale_items WHERE id=? AND sale_id=? FOR UPDATE');
        $itemStmt->execute([$itemId, $saleId]);
        $item = $itemStmt->fetch();
        if (!$item) throw new RuntimeException('Sale item not found.');
        $remaining = (int)$item['qty'] - (int)$item['returned_qty'];
        if ($qty > $remaining) throw new RuntimeException('Return quantity exceeds sold quantity.');

        $stockId = (int)$item['stock_id'];
        $locationType = (string)($item['stock_location_type'] ?? '');
        $locationId = $item['stock_location_id'] !== null ? (int)$item['stock_location_id'] : 0;
        if (!in_array($locationType, ['factory','branch','van'], true) ||
            ($locationType !== 'factory' && $locationId <= 0)) {
            throw new RuntimeException('This historical sale has no reliable stock-source snapshot. Owner reconciliation is required before returning stock.');
        }
        // Preserve the common stock-row -> location-row lock order used by POS
        // sales and online reservations.
        $stockLock = $pdo->prepare('SELECT id FROM stock WHERE id=? AND deleted_at IS NULL FOR UPDATE');
        $stockLock->execute([$stockId]);
        if (!$stockLock->fetchColumn()) throw new RuntimeException('Historical sale product no longer exists; owner reconciliation is required.');
        $after = add_location_stock($pdo, $locationType, $locationId, $stockId, $qty);
        $pdo->prepare('UPDATE stock SET sold_qty=GREATEST(sold_qty-?,0) WHERE id=?')->execute([$qty, $stockId]);
        $pdo->prepare('UPDATE sale_items SET returned_qty=returned_qty+? WHERE id=?')->execute([$qty, $itemId]);
        insert_stock_movement($pdo, [
            'stock_id'=>$stockId,'branch_id'=>$locationType==='branch'?$locationId:null,'location_type'=>$locationType,'location_id'=>$locationType==='factory'?null:$locationId,
            'movement_type'=>'stock_in','qty_change'=>$qty,'balance_after'=>$after,'reference_type'=>'sale_return','reference_id'=>$saleId,
            'note'=>'Returned stock: '.substr($reason,0,180),'created_by'=>(int)$user['id']
        ]);
        $refundTotal += ((float)$item['unit_price']) * $qty;
        $cogs += ((float)$item['cost_price']) * $qty;
    }
    $totalsStmt = $pdo->prepare('SELECT COALESCE(SUM(qty),0) sold_qty, COALESCE(SUM(returned_qty),0) returned_qty FROM sale_items WHERE sale_id=?');
    $totalsStmt->execute([$saleId]);
    $totals = $totalsStmt->fetch() ?: ['sold_qty' => 0, 'returned_qty' => 0];
    $fullyReturned = (int)$totals['sold_qty'] > 0 && (int)$totals['returned_qty'] >= (int)$totals['sold_qty'];
    $newStatus = $fullyReturned ? 'returned' : 'completed';
    $newPaymentStatus = $fullyReturned ? 'refunded' : (string)$sale['payment_status'];
    $pdo->prepare('UPDATE sales SET returned_amount=LEAST(total_amount, COALESCE(returned_amount,0)+?), sale_status=?, payment_status=?, cancelled_by=?, cancelled_at=NOW(), cancellation_reason=? WHERE id=?')
        ->execute([$refundTotal, $newStatus, $newPaymentStatus, (int)$user['id'], substr($reason,0,255), $saleId]);
    if (!empty($sale['customer_id'])) {
        $reversePoints = (int)floor($refundTotal / 100);
        if ($reversePoints > 0) add_loyalty_points($pdo, (int)$sale['customer_id'], -$reversePoints, 'redeem', $saleId, 'sale_return', $saleId, 'Points reversed for returned items', (int)$user['id']);
    }
    post_sale_reversal_accounting($pdo, $saleId, (int)$sale['branch_id'], $refundTotal, $cogs, (int)$user['id'], min((float)$sale['paid_amount'], $refundTotal), (string)$sale['payment_method']);
    create_system_alert($pdo, 'refund', 'warning', 'Refund/return recorded', 'Sale ID '.$saleId.' return Rs. '.number_format($refundTotal,2), (int)$sale['branch_id'], 'sales', $saleId, (int)$user['id']);
    log_activity($pdo, (int)$user['id'], $fullyReturned ? 'sale_returned' : 'sale_partially_returned', 'Sale items returned: Rs. '.$refundTotal, 'sale', $saleId, 'sales', 'warning', true);
    $pdo->commit();
    json_response(['status'=>'success','message'=>'Return recorded, stock restored and accounting reversal posted.','refund_amount'=>$refundTotal]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_response(['status'=>'error','message'=>$e->getMessage()], 400);
}
