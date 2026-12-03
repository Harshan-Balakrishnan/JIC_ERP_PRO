<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'suppliers.view');
$q = trim($_GET['q'] ?? '');
$sql = 'SELECT id, supplier_code, supplier_name, contact_person, phone, email, current_balance, status FROM suppliers WHERE deleted_at IS NULL';
$params=[];
if ($q !== '') { $sql .= ' AND (supplier_name LIKE ? OR supplier_code LIKE ? OR phone LIKE ?)'; $like="%$q%"; $params=[$like,$like,$like]; }
$sql .= ' ORDER BY supplier_name LIMIT 100';
$stmt=$pdo->prepare($sql); $stmt->execute($params);
echo json_encode(['status'=>'success','data'=>$stmt->fetchAll()]);
