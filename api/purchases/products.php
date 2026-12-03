<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'purchases.view');
$q=trim($_GET['q'] ?? '');
$sql='SELECT id, product_name, price, cost_price, current_stock FROM stock WHERE deleted_at IS NULL AND status="active"';
$params=[];
if($q!==''){ $sql.=' AND product_name LIKE ?'; $params[]="%$q%"; }
$sql.=' ORDER BY product_name LIMIT 100';
$stmt=$pdo->prepare($sql); $stmt->execute($params);
echo json_encode(['status'=>'success','data'=>$stmt->fetchAll()]);
