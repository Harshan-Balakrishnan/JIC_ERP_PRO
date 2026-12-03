<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/accounting.php';
require_once __DIR__ . '/../../app/helpers/inventory.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/response.php';

$user = require_permission($pdo, 'purchases.receive');
require_method('POST');
verify_csrf();

$po_id = (int)($_POST['purchase_order_id'] ?? 0);
if ($po_id <= 0) json_response(['status'=>'error','message'=>'Purchase order is required'], 422);

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id=? AND deleted_at IS NULL FOR UPDATE');
    $stmt->execute([$po_id]);
    $po = $stmt->fetch();
    if (!$po || in_array($po['po_status'], ['received','cancelled'], true)) throw new RuntimeException('Invalid purchase order status');

    $items = $pdo->prepare('SELECT * FROM purchase_order_items WHERE purchase_order_id=?');
    $items->execute([$po_id]);
    $inventoryValue = 0.00;

    foreach ($items->fetchAll() as $it) {
        $qty = (int)$it['qty'];
        $unitCost = (float)$it['unit_cost'];
        $pdo->prepare('UPDATE stock SET cost_price=?, updated_at=NOW() WHERE id=?')->execute([$unitCost, $it['stock_id']]);
        $locationType = branch_location_type($pdo, (int)$po['branch_id']);
        $balance = add_location_stock($pdo, $locationType, $locationType === 'factory' ? 0 : (int)$po['branch_id'], (int)$it['stock_id'], $qty);
        $pdo->prepare('UPDATE purchase_order_items SET received_qty=qty WHERE id=?')->execute([$it['id']]);
        $inventoryValue += $qty * $unitCost;
        insert_stock_movement($pdo, [
            'stock_id' => $it['stock_id'],
            'branch_id' => $po['branch_id'],
            'location_type' => $locationType,
            'location_id' => $locationType === 'factory' ? null : $po['branch_id'],
            'movement_type' => 'stock_in',
            'qty_change' => $qty,
            'balance_after' => $balance,
            'reference_type' => 'purchase_order',
            'reference_id' => $po_id,
            'note' => 'Purchase received ' . $po['po_no'],
            'created_by' => $user['id'],
        ]);
    }

    post_purchase_receipt_accounting($pdo, $po_id, (int)$po['branch_id'], $inventoryValue, (int)$user['id'], (float)($po['paid_amount'] ?? 0));
    $pdo->prepare('UPDATE purchase_orders SET po_status="received" WHERE id=?')->execute([$po_id]);
    log_activity($pdo, (int)$user['id'], 'purchase_received', 'PO ' . $po['po_no'] . ' received', 'purchase_order', $po_id);
    $pdo->commit();
    json_response(['status'=>'success','message'=>'Purchase received, stock updated, and accounting posted']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_response(['status'=>'error','message'=>'Receive failed: '.$e->getMessage()], 422);
}
