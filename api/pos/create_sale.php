<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/accounting.php';
require_once __DIR__ . '/../../app/helpers/inventory.php';
require_once __DIR__ . '/../../app/helpers/control_monitoring.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/pos_idempotency.php';

require_method('POST');
$user = require_permission($pdo, 'pos.create_sale');
verify_csrf();
try {
    $normalized = pos_normalize_intent(request_payload());
} catch (InvalidArgumentException $e) {
    json_response(['status'=>'error','message'=>$e->getMessage(),'definitive'=>true], 422);
}
$requestKey = $normalized['request_id'];
$requestHash = $normalized['fingerprint'];
$intent = $normalized['intent'];
$items = $intent['items'];
$discount = $intent['discount_minor'] / 100;
$tendered = $intent['tendered_minor'] / 100;
$customerId = $intent['customer_id'];
$paymentMethod = $intent['payment_method'];
$cashierId = (int)$user['id'];
$branchId = (int)($user['branch_id'] ?? 0);
if ($branchId <= 0) {
    json_response(['status'=>'error','message'=>'Your cashier account must be assigned to a branch before creating a sale.'], 403);
}

try {
  $pdo->beginTransaction();
  $prior = pos_request_claim($pdo, $cashierId, $requestKey, $requestHash);
  if ($prior !== null) {
      $pdo->commit();
      json_response($prior + ['duplicate'=>true]);
  }
  $subtotal = 0.0; $validated = []; $totalCogs = 0.0;
  $activeShift = active_shift_for_user($pdo, (int)$user['id'], $branchId);
  $shiftId = $activeShift ? (int)$activeShift['id'] : null;

  if ($customerId > 0) {
      $cust = $pdo->prepare('SELECT id FROM customers WHERE id=? AND deleted_at IS NULL AND status="active" FOR UPDATE');
      $cust->execute([$customerId]);
      if (!$cust->fetchColumn()) throw new RuntimeException('Selected customer was not found.');
  } else {
      $customerId = null;
  }

  foreach ($items as $item) {
    $stockId = (int)($item['stock_id'] ?? 0); $qty = (int)($item['qty'] ?? 0);
    if ($stockId <= 0 || $qty <= 0) throw new RuntimeException('Invalid product quantity');
    $stmt = $pdo->prepare('SELECT id, product_name, price, cost_price, current_stock FROM stock WHERE id=? AND deleted_at IS NULL AND status="active" FOR UPDATE');
    $stmt->execute([$stockId]); $product = $stmt->fetch();
    if (!$product) throw new RuntimeException('Product not found');

    // The cashier's assigned branch is authoritative. Missing branch stock is zero,
    // never a reason to silently consume factory stock.
    $stockSource = branch_location_type($pdo, $branchId);
    $stockLocationId = $stockSource === 'factory' ? 0 : $branchId;
    $availableQty = lock_location_stock($pdo, $stockSource, $stockLocationId, $stockId);
    $heldQty = inventory_reserved_quantity($pdo, $stockId, $stockSource, $stockLocationId);
    if ($availableQty - $heldQty < $qty) {
        throw new RuntimeException($product['product_name'].' has insufficient unreserved stock at this location');
    }

    $lineTotal = round((float)$product['price'] * $qty, 2);
    $lineCogs = round((float)$product['cost_price'] * $qty, 2);
    $subtotal += $lineTotal; $totalCogs += $lineCogs;
    $validated[] = ['product'=>$product, 'qty'=>$qty, 'line_total'=>$lineTotal, 'line_cogs'=>$lineCogs, 'source'=>$stockSource, 'source_id'=>$stockLocationId, 'available'=>$availableQty];
  }
  if ($discount < 0 || $discount > $subtotal) throw new RuntimeException('Invalid discount amount');
  $total = round($subtotal - $discount, 2);
  if ($tendered < 0) throw new RuntimeException('Invalid paid amount');
  $paid = $paymentMethod === 'credit' ? 0.0 : min($tendered, $total);
  $change = $paymentMethod === 'credit' ? 0.0 : max(0.0, $tendered - $total);
  $outstanding = max(0.0, $total - $paid);
  $status = $outstanding <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
  $invoiceNo = 'JIC-' . date('Ymd-His') . '-' . random_int(100, 999);
  $stmt = $pdo->prepare('INSERT INTO sales (invoice_no, branch_id, customer_id, cashier_id, shift_id, subtotal, discount_amount, total_amount, paid_amount, balance_amount, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
  $stmt->execute([$invoiceNo, $branchId, $customerId, (int)$user['id'], $shiftId, $subtotal, $discount, $total, $paid, $outstanding, $paymentMethod, $status]);
  $saleId = (int)$pdo->lastInsertId();

  $itemStmt = $pdo->prepare('INSERT INTO sale_items (sale_id, stock_id, product_name, qty, unit_price, cost_price, line_total, stock_location_type, stock_location_id) VALUES (?,?,?,?,?,?,?,?,?)');
  foreach ($validated as $row) {
    $p = $row['product']; $qty = $row['qty'];
    $itemStmt->execute([$saleId, $p['id'], $p['product_name'], $qty, $p['price'], $p['cost_price'], $row['line_total'], $row['source'], $row['source'] === 'factory' ? null : $row['source_id']]);
    $after = add_location_stock($pdo, $row['source'], (int)$row['source_id'], (int)$p['id'], -$qty);
    $pdo->prepare('UPDATE stock SET sold_qty=sold_qty+? WHERE id=?')->execute([$qty, $p['id']]);
    insert_stock_movement($pdo, [
        'stock_id'=>$p['id'], 'branch_id'=>$row['source'] === 'branch' ? $row['source_id'] : null, 'location_type'=>$row['source'], 'location_id'=>$row['source'] === 'factory' ? null : $row['source_id'],
        'movement_type'=>'sale', 'qty_change'=>-$qty, 'balance_after'=>$after, 'reference_type'=>'sale', 'reference_id'=>$saleId, 'note'=>'POS sale '.$invoiceNo, 'created_by'=>$user['id']
    ]);
  }

  if ($customerId !== null) {
      $points = (int)floor($total / 100);
      $pdo->prepare('UPDATE customers SET total_spent=total_spent+?, visit_count=visit_count+1, last_purchase_at=NOW() WHERE id=?')
          ->execute([$total, $customerId]);
      if ($points > 0) {
          add_loyalty_points($pdo, $customerId, $points, 'earn', $saleId, 'sale', $saleId, 'Auto-earned from invoice '.$invoiceNo, (int)$user['id']);
      }
  }

  post_sale_accounting($pdo, $saleId, $branchId, $total, $paid, $totalCogs, $paymentMethod, (int)$user['id']);
  log_activity($pdo, (int)$user['id'], 'sale_created', 'Invoice '.$invoiceNo.' total Rs. '.$total.($shiftId ? ' | Shift '.$shiftId : ''), 'sale', $saleId);
  $result = ['status'=>'success','message'=>'Sale completed successfully','invoice_no'=>$invoiceNo,'sale_id'=>$saleId,'total'=>$total,'paid'=>$paid,'change_amount'=>$change,'balance'=>$outstanding];
  pos_request_complete($pdo, $cashierId, $requestKey, $saleId, $result);
  $pdo->commit();
  json_response($result);
} catch (PosRequestConflict $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  json_response(['status'=>'error','message'=>$e->getMessage()], 409);
} catch (PDOException | LogicException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('POS request failed: ' . $e->getMessage());
  json_response(['status'=>'error','message'=>'Sale outcome must be checked. Retry the same request or contact the owner.'], 500);
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  json_response(['status'=>'error','message'=>$e->getMessage(),'definitive'=>true], 422);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('POS request failed: ' . $e->getMessage());
  json_response(['status'=>'error','message'=>'Sale outcome must be checked. Retry the same request or contact the owner.'], 500);
}
