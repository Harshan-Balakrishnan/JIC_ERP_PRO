<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_once __DIR__ . '/../../app/helpers/inventory.php';
require_once __DIR__ . '/../../app/helpers/response.php';

require_method('POST');
$user = require_permission($pdo, 'inventory.adjust');
verify_csrf();
$stockId = (int)($_POST['stock_id'] ?? 0); $type = $_POST['adjustment_type'] ?? ''; $qty = (int)($_POST['qty'] ?? 0); $reason = trim($_POST['reason'] ?? '');
$allowed = ['stock_in','stock_out','damage','expired','correction'];
if ($stockId <= 0 || $qty <= 0 || !in_array($type, $allowed, true) || $reason === '') json_response(['status'=>'error','message'=>'Invalid stock movement data'], 422);
try {
  $pdo->beginTransaction();
  $stmt = $pdo->prepare('SELECT id, current_stock, branch_id FROM stock WHERE id=? AND deleted_at IS NULL FOR UPDATE'); $stmt->execute([$stockId]); $stock = $stmt->fetch();
  if (!$stock) throw new RuntimeException('Product not found');
  $branchId = $stock['branch_id'] !== null ? (int)$stock['branch_id'] : null;
  $locationType = branch_location_type($pdo, $branchId);
  $locationId = $locationType === 'factory' ? 0 : (int)$branchId;
  $old = lock_location_stock($pdo, $locationType, $locationId, $stockId);
  if ($type === 'stock_in') { $new = $old + $qty; $change = $qty; }
  elseif ($type === 'correction') { $new = $qty; $change = $new - $old; }
  else { if ($old < $qty) throw new RuntimeException('Not enough stock available'); $new = $old - $qty; $change = -$qty; }
  set_location_stock($pdo, $locationType, $locationId, $stockId, $new);
  if ($type === 'damage' || $type === 'expired') $pdo->prepare('UPDATE stock SET damaged_qty = damaged_qty + ?, updated_at=NOW() WHERE id=?')->execute([$qty, $stockId]);
  $adjNo = 'ADJ-' . date('Ymd-His') . '-' . random_int(100,999);
  $pdo->prepare('INSERT INTO inventory_adjustments (adjustment_no, stock_id, branch_id, adjustment_type, qty, old_stock, new_stock, reason, created_by) VALUES (?,?,?,?,?,?,?,?,?)')
      ->execute([$adjNo, $stockId, $branchId, $type, $qty, $old, $new, $reason, $user['id']]);
  $adjId = (int)$pdo->lastInsertId();
  $moveType = $type === 'expired' ? 'damage' : ($type === 'correction' ? 'adjustment' : $type);
  insert_stock_movement($pdo, ['stock_id'=>$stockId, 'branch_id'=>$branchId, 'location_type'=>$locationType, 'location_id'=>$locationType === 'factory' ? null : $locationId, 'movement_type'=>$moveType, 'qty_change'=>$change, 'balance_after'=>$new, 'reference_type'=>'inventory_adjustment', 'reference_id'=>$adjId, 'note'=>$reason, 'created_by'=>$user['id']]);
  log_activity($pdo, $user['id'], 'inventory_adjustment', $adjNo . ' ' . $type . ' qty ' . $qty, 'inventory_adjustment', $adjId);
  $pdo->commit(); json_response(['status'=>'success','message'=>'Stock movement saved successfully','adjustment_no'=>$adjNo]);
} catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); if (str_contains(strtolower($e->getMessage()), 'stock')) create_system_alert($pdo, 'negative_stock_attempt', 'critical', 'Stock operation blocked', $e->getMessage(), null, 'stock', $stockId > 0 ? $stockId : null, (int)$user['id']); json_response(['status'=>'error','message'=>$e->getMessage()], 400); }
