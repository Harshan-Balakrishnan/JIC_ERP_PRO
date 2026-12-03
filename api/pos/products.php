<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
$user = require_permission($pdo, 'pos.view');
require_method('GET');
$q = trim($_GET['q'] ?? '');
$branchId = (int)($user['branch_id'] ?? 0);
$sql = 'SELECT s.id, s.product_name, s.product_name_ta, s.product_name_si, s.price, s.image_path,
               COALESCE(bi.quantity, s.current_stock) AS current_stock,
               s.reorder_level, c.name AS category_name
        FROM stock s
        JOIN categories c ON c.id=s.category_id
        LEFT JOIN branch_inventory bi ON bi.stock_id=s.id AND bi.branch_id=:branch_id AND bi.deleted_at IS NULL
        WHERE s.deleted_at IS NULL AND s.status="active"';
$params = [':branch_id' => $branchId > 0 ? $branchId : -1];
if ($q !== '') { $sql .= ' AND (s.product_name LIKE :q OR s.product_name_ta LIKE :q OR s.product_name_si LIKE :q OR c.name LIKE :q OR s.barcode LIKE :q)'; $params[':q'] = "%$q%"; }
$sql .= ' ORDER BY c.name ASC, s.product_name ASC LIMIT 100';
$stmt = $pdo->prepare($sql); $stmt->execute($params);
json_response(['status'=>'success','data'=>$stmt->fetchAll()]);
