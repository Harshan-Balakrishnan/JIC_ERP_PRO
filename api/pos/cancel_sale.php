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
$reason = trim((string)($payload['reason'] ?? 'Sale cancelled'));
if ($saleId <= 0) json_response(['status' => 'error', 'message' => 'Invalid sale.'], 422);

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM sales WHERE id=? AND deleted_at IS NULL FOR UPDATE');
    $stmt->execute([$saleId]);
    $sale = $stmt->fetch();
    if (!$sale) throw new RuntimeException('Sale not found.');
    if (($sale['sale_status'] ?? '') !== 'completed') throw new RuntimeException('Only completed sales can be cancelled.');

    $items = $pdo->prepare('SELECT * FROM sale_items WHERE sale_id=? ORDER BY stock_id,id');
    $items->execute([$saleId]);
    $saleItems = $items->fetchAll();
    $cogs = 0.0;
    foreach ($saleItems as $item) {
        $qty = (int)$item['qty'];
        $stockId = (int)$item['stock_id'];
        $locationType = (string)($item['stock_location_type'] ?? '');
        $locationId = $item['stock_location_id'] !== null ? (int)$item['stock_location_id'] : 0;
        if (!in_array($locationType, ['factory','branch','van'], true) ||
            ($locationType !== 'factory' && $locationId <= 0)) {
            throw new RuntimeException('This historical sale has no reliable stock-source snapshot. Owner reconciliation is required before cancellation.');
        }
        // Preserve the common stock-row -> location-row lock order used by POS
        // sales and online reservations.
        $stockLock = $pdo->prepare('SELECT id FROM stock WHERE id=? AND deleted_at IS NULL FOR UPDATE');
        $stockLock->execute([$stockId]);
        if (!$stockLock->fetchColumn()) throw new RuntimeException('Historical sale product no longer exists; owner reconciliation is required.');
        $after = add_location_stock($pdo, $locationType, $locationId, $stockId, $qty);
        $pdo->prepare('UPDATE stock SET sold_qty=GREATEST(sold_qty-?,0) WHERE id=?')->execute([$qty, $stockId]);
        $pdo->prepare('UPDATE sale_items SET returned_qty=qty WHERE id=?')->execute([(int)$item['id']]);
        insert_stock_movement($pdo, [
            'stock_id' => $stockId,
            'branch_id' => $locationType === 'branch' ? $locationId : null,
            'location_type' => $locationType,
            'location_id' => $locationType === 'factory' ? null : $locationId,
            'movement_type' => 'stock_in',
            'qty_change' => $qty,
            'balance_after' => $after,
            'reference_type' => 'sale_cancel',
            'reference_id' => $saleId,
            'note' => 'Sale cancellation stock restore: ' . substr($reason, 0, 180),
            'created_by' => (int)$user['id']
        ]);
        $cogs += ((float)$item['cost_price']) * $qty;
    }
    $upd = $pdo->prepare('UPDATE sales SET sale_status="cancelled", payment_status="refunded", cancelled_by=?, cancelled_at=NOW(), cancellation_reason=? WHERE id=?');
    $upd->execute([(int)$user['id'], substr($reason, 0, 255), $saleId]);
    if (!empty($sale['customer_id'])) {
        $earned = $pdo->prepare('SELECT COALESCE(SUM(points_change),0) FROM customer_loyalty_ledger WHERE sale_id=? AND ledger_type="earn"');
        $earned->execute([$saleId]);
        $earnedPoints = (int)$earned->fetchColumn();
        if ($earnedPoints > 0) add_loyalty_points($pdo, (int)$sale['customer_id'], -$earnedPoints, 'redeem', $saleId, 'sale_cancel', $saleId, 'Points reversed for cancelled sale', (int)$user['id']);
    }
    post_sale_reversal_accounting($pdo, $saleId, (int)$sale['branch_id'], (float)$sale['total_amount'], $cogs, (int)$user['id'], (float)$sale['paid_amount'], (string)$sale['payment_method']);
    create_system_alert($pdo, 'sale_cancellation', 'warning', 'Sale cancelled', 'Sale ID '.$saleId.' cancelled. Reason: '.substr($reason,0,150), (int)$sale['branch_id'], 'sales', $saleId, (int)$user['id']);
    log_activity($pdo, (int)$user['id'], 'sale_cancelled', 'Sale cancelled: ' . $reason, 'sale', $saleId, 'sales', 'warning', true);
    $pdo->commit();
    json_response(['status' => 'success', 'message' => 'Sale cancelled and stock restored.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_response(['status' => 'error', 'message' => $e->getMessage()], 400);
}
