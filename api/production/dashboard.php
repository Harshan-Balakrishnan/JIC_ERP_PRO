<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'production.view');
try {
  $summary = [
    'month_cost' => (float)$pdo->query("SELECT COALESCE(SUM(total_cost),0) FROM production_batches WHERE status='completed' AND deleted_at IS NULL AND MONTH(completed_at)=MONTH(CURRENT_DATE()) AND YEAR(completed_at)=YEAR(CURRENT_DATE())")->fetchColumn(),
    'completed_batches' => (int)$pdo->query("SELECT COUNT(*) FROM production_batches WHERE status='completed' AND deleted_at IS NULL AND DATE(completed_at)=CURRENT_DATE()")->fetchColumn(),
    'raw_value' => (float)$pdo->query('SELECT COALESCE(SUM(current_qty * unit_cost),0) FROM raw_materials WHERE deleted_at IS NULL')->fetchColumn(),
    'low_raw' => (int)$pdo->query('SELECT COUNT(*) FROM raw_materials WHERE deleted_at IS NULL AND current_qty <= reorder_level')->fetchColumn()
  ];
  $raw = $pdo->query('SELECT id, material_name, unit, unit_cost, current_qty, reorder_level FROM raw_materials WHERE deleted_at IS NULL ORDER BY material_name LIMIT 20')->fetchAll();
  $batches = $pdo->query('SELECT pb.id, pb.batch_no, r.recipe_name, pb.planned_qty, pb.produced_qty, pb.total_cost, pb.status FROM production_batches pb JOIN recipes r ON r.id=pb.recipe_id WHERE pb.deleted_at IS NULL ORDER BY pb.id DESC LIMIT 30')->fetchAll();
  echo json_encode(['status'=>'success','summary'=>$summary,'raw_materials'=>$raw,'batches'=>$batches]);
} catch (Throwable $e) { http_response_code(500); echo json_encode(['status'=>'error','message'=>'Unable to load production dashboard']); }
