<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'inventory.view');
$stmt = $pdo->query('SELECT sm.created_at, sm.movement_type, sm.qty_change, sm.balance_after, sm.note, s.product_name FROM stock_movements sm JOIN stock s ON s.id=sm.stock_id ORDER BY sm.created_at DESC LIMIT 300');
echo json_encode(['status'=>'success','data'=>$stmt->fetchAll()]);
