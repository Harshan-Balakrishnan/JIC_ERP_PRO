<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_permission($pdo, 'products.manage');
require_method('GET');
$q = trim((string)($_GET['q'] ?? ''));
$sql = 'SELECT s.id,s.product_name,s.product_name_ta,s.product_name_si,s.barcode,s.category_id,s.price,s.cost_price,s.image_path,s.current_stock,s.reorder_level,s.status,c.name AS category_name FROM stock s LEFT JOIN categories c ON c.id=s.category_id WHERE s.deleted_at IS NULL';
$params=[];
if ($q !== '') { $sql .= ' AND (s.product_name LIKE :q OR s.product_name_ta LIKE :q OR s.product_name_si LIKE :q OR s.barcode LIKE :q OR c.name LIKE :q)'; $params[':q']='%'.$q.'%'; }
$sql .= ' ORDER BY s.product_name ASC LIMIT 500';
$stmt=$pdo->prepare($sql); $stmt->execute($params);
$cats=$pdo->query("SELECT id,name FROM categories WHERE status='active' AND deleted_at IS NULL ORDER BY name")->fetchAll();
json_response(['status'=>'success','data'=>$stmt->fetchAll(),'categories'=>$cats]);
