<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/accounting.php';
require_once __DIR__ . '/../../app/helpers/inventory.php';
require_once __DIR__ . '/../../app/helpers/response.php';

$user = require_permission($pdo, 'production.manage');
require_method('POST');
verify_csrf();

$batchId = (int)($_POST['batch_id'] ?? 0);
$producedQty = (float)($_POST['produced_qty'] ?? 0);
$wasteQty = (float)($_POST['waste_qty'] ?? 0);
if ($batchId <= 0 || $producedQty <= 0 || $wasteQty < 0) json_response(['status'=>'error','message'=>'Invalid completion data'], 422);

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT pb.*, r.stock_id FROM production_batches pb JOIN recipes r ON r.id=pb.recipe_id WHERE pb.id=? AND pb.deleted_at IS NULL FOR UPDATE');
    $stmt->execute([$batchId]);
    $batch = $stmt->fetch();
    if (!$batch) throw new RuntimeException('Production batch not found');
    if ($batch['status'] !== 'planned') throw new RuntimeException('Only planned batches can be completed');

    $items = $pdo->prepare('SELECT ri.raw_material_id, ri.qty_required, rm.unit_cost, rm.current_qty FROM recipe_items ri JOIN raw_materials rm ON rm.id=ri.raw_material_id WHERE ri.recipe_id=? FOR UPDATE');
    $items->execute([$batch['recipe_id']]);
    $materials = $items->fetchAll();
    if (!$materials) throw new RuntimeException('Recipe has no raw materials');

    $materialCost = 0.00;
    foreach ($materials as $m) {
        $qtyUsed = (float)$m['qty_required'] * $producedQty;
        if ((float)$m['current_qty'] < $qtyUsed) throw new RuntimeException('Not enough raw material stock to complete this batch');
        $cost = $qtyUsed * (float)$m['unit_cost'];
        $materialCost += $cost;
        $pdo->prepare('UPDATE raw_materials SET current_qty = current_qty - ?, updated_at=NOW() WHERE id=?')->execute([$qtyUsed, $m['raw_material_id']]);
        $pdo->prepare('INSERT INTO production_material_usage (production_batch_id, raw_material_id, qty_used, unit_cost, total_cost) VALUES (?,?,?,?,?)')->execute([$batchId, $m['raw_material_id'], $qtyUsed, $m['unit_cost'], $cost]);
        $pdo->prepare('INSERT INTO raw_material_movements (raw_material_id, movement_type, qty, reference_type, reference_id, note, created_by) VALUES (?,"production_use",?,"production_batch",?,?,?)')->execute([$m['raw_material_id'], -$qtyUsed, $batchId, $batch['batch_no'], $user['id']]);
    }

    $labourCost = (float)$batch['labour_cost'];
    $overheadCost = (float)$batch['overhead_cost'];
    $totalCost = $materialCost + $labourCost + $overheadCost;
    $costPerUnit = $producedQty > 0 ? $totalCost / $producedQty : 0;
    $pdo->prepare('UPDATE production_batches SET produced_qty=?, waste_qty=?, material_cost=?, total_cost=?, cost_per_unit=?, status="completed", started_at=COALESCE(started_at,NOW()), completed_at=NOW(), updated_at=NOW() WHERE id=?')
        ->execute([$producedQty, $wasteQty, $materialCost, $totalCost, $costPerUnit, $batchId]);

    $stock = $pdo->prepare('SELECT current_stock, branch_id FROM stock WHERE id=? FOR UPDATE');
    $stock->execute([$batch['stock_id']]);
    $s = $stock->fetch();
    if (!$s) throw new RuntimeException('Finished goods stock item not found');
    $qtyToAdd = (int)round($producedQty);
    if ($qtyToAdd <= 0) throw new RuntimeException('Produced quantity rounds to zero stock units.');
    $targetBranchId = $batch['branch_id'] !== null ? (int)$batch['branch_id'] : ($s['branch_id'] !== null ? (int)$s['branch_id'] : null);
    $locationType = branch_location_type($pdo, $targetBranchId);
    $locationId = $locationType === 'factory' ? 0 : (int)$targetBranchId;
    $pdo->prepare('UPDATE stock SET cost_price=?, updated_at=NOW() WHERE id=?')->execute([$costPerUnit, $batch['stock_id']]);
    $newStock = add_location_stock($pdo, $locationType, $locationId, (int)$batch['stock_id'], $qtyToAdd);
    insert_stock_movement($pdo, [
        'stock_id' => $batch['stock_id'],
        'branch_id' => $locationType === 'branch' ? $locationId : null,
        'location_type' => $locationType,
        'location_id' => $locationType === 'factory' ? null : $locationId,
        'movement_type' => 'stock_in',
        'qty_change' => $qtyToAdd,
        'balance_after' => $newStock,
        'reference_type' => 'production_batch',
        'reference_id' => $batchId,
        'note' => 'Finished goods from ' . $batch['batch_no'],
        'created_by' => $user['id'],
    ]);

    post_production_accounting($pdo, $batchId, $locationType === 'branch' ? $locationId : null, $materialCost, $labourCost, $overheadCost, (int)$user['id']);
    log_activity($pdo, (int)$user['id'], 'production_batch_completed', $batch['batch_no'], 'production_batch', $batchId);
    $pdo->commit();
    json_response(['status'=>'success','message'=>'Production completed, finished stock updated, and accounting posted']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_response(['status'=>'error','message'=>$e->getMessage()], 422);
}
