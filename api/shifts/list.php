<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_method('GET');
$user = require_login();
if (($user['role_name'] ?? '') !== 'Owner' && ($user['role_name'] ?? '') !== 'Super Admin') require_any_permission($pdo, ['shifts.open','shifts.close_own','shifts.view_all']);
$from = $_GET['from'] ?? date('Y-m-d'); $to = $_GET['to'] ?? date('Y-m-d');
$where = 'DATE(cs.opened_at) BETWEEN ? AND ?'; $params = [$from, $to];
if (!in_array($user['role_name'] ?? '', ['Super Admin','Owner','Manager','Accountant'], true)) { $where .= ' AND cs.cashier_id=?'; $params[] = (int)$user['id']; }
$stmt = $pdo->prepare("SELECT cs.*, COALESCE(b.branch_name,b.name) branch_name, u.full_name cashier_name FROM cashier_shifts cs JOIN branches b ON b.id=cs.branch_id JOIN users u ON u.id=cs.cashier_id WHERE $where ORDER BY cs.opened_at DESC LIMIT 200");
$stmt->execute($params);
json_response(['status'=>'success','data'=>$stmt->fetchAll()]);
