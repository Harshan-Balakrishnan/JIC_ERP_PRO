<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'production.view');
try {
  $stmt = $pdo->query('SELECT r.id, r.recipe_name, s.product_name FROM recipes r JOIN stock s ON s.id=r.stock_id WHERE r.deleted_at IS NULL AND r.status="active" ORDER BY r.recipe_name');
  echo json_encode(['status'=>'success','data'=>$stmt->fetchAll()]);
} catch (Throwable $e) { http_response_code(500); echo json_encode(['status'=>'error','message'=>'Unable to load recipes']); }
