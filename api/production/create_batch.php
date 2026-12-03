<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
$user = require_permission($pdo, 'production.manage');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['status'=>'error','message'=>'Method not allowed']); exit; }
require_method('POST'); verify_csrf();
$recipeId = (int)($_POST['recipe_id'] ?? 0);
$plannedQty = (float)($_POST['planned_qty'] ?? 0);
$labourCost = (float)($_POST['labour_cost'] ?? 0);
$overheadCost = (float)($_POST['overhead_cost'] ?? 0);
$notes = trim($_POST['notes'] ?? '');
if ($recipeId <= 0 || $plannedQty <= 0 || $labourCost < 0 || $overheadCost < 0) { echo json_encode(['status'=>'error','message'=>'Invalid production batch data']); exit; }
try {
  $stmt = $pdo->prepare('SELECT id FROM recipes WHERE id=? AND status="active" AND deleted_at IS NULL');
  $stmt->execute([$recipeId]);
  if (!$stmt->fetch()) { throw new RuntimeException('Recipe not found'); }
  $batchNo = 'PROD-' . date('Ymd-His') . '-' . random_int(100,999);
  $pdo->prepare('INSERT INTO production_batches (batch_no, recipe_id, planned_qty, labour_cost, overhead_cost, status, notes, created_by) VALUES (?,?,?,?,?,?,?,?)')
      ->execute([$batchNo, $recipeId, $plannedQty, $labourCost, $overheadCost, 'planned', $notes, $user['id']]);
  log_activity($pdo, $user['id'], 'production_batch_created', $batchNo);
  echo json_encode(['status'=>'success','message'=>'Production batch created successfully']);
} catch (Throwable $e) { http_response_code(400); echo json_encode(['status'=>'error','message'=>$e->getMessage()]); }
