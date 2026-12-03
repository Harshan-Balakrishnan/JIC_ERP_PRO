<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'inventory.view');
$q = trim($_GET['q'] ?? '');
$filter = $_GET['filter'] ?? '';
$where = ['s.deleted_at IS NULL'];
$params = [];
if ($q !== '') { $where[] = '(s.product_name LIKE :q OR s.product_name_ta LIKE :q OR s.product_name_si LIKE :q OR s.barcode LIKE :q OR s.batch_no LIKE :q OR c.name LIKE :q)'; $params[':q'] = "%$q%"; }
if ($filter === 'low') { $where[] = 's.current_stock <= s.reorder_level'; }
if ($filter === 'expired') { $where[] = 's.expiry_date IS NOT NULL AND s.expiry_date < CURDATE()'; }
$sql = 'SELECT s.id, s.product_name, s.product_name_ta, s.product_name_si, s.barcode, s.batch_no, s.price, s.cost_price, s.image_path, s.current_stock, s.reorder_level, s.expiry_date, c.name AS category_name,
        (s.current_stock * s.cost_price) AS stock_value,
        CASE WHEN s.expiry_date IS NOT NULL AND s.expiry_date < CURDATE() THEN "Expired" WHEN s.current_stock <= s.reorder_level THEN "Low Stock" ELSE "OK" END AS stock_status
        FROM stock s LEFT JOIN categories c ON c.id=s.category_id WHERE '.implode(' AND ', $where).' ORDER BY s.product_name ASC LIMIT 500';
$stmt = $pdo->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
$sumStmt = $pdo->query('SELECT COALESCE(SUM(current_stock * cost_price),0) stock_value, COALESCE(SUM(current_stock),0) total_units, SUM(CASE WHEN current_stock <= reorder_level THEN 1 ELSE 0 END) low_stock_count FROM stock WHERE deleted_at IS NULL');
$summary = $sumStmt->fetch();
$damageStmt = $pdo->query("SELECT COALESCE(SUM(ABS(qty_change)),0) FROM stock_movements WHERE movement_type IN ('damage') AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
$summary['damage_month'] = (int)$damageStmt->fetchColumn();
echo json_encode(['status'=>'success','summary'=>$summary,'data'=>$rows]);
