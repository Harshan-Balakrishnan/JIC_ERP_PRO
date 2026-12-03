<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_method('GET');
$user = require_permission($pdo, 'closing.view');
$from = $_GET['from'] ?? date('Y-m-01'); $to = $_GET['to'] ?? date('Y-m-d');
$stmt = $pdo->prepare('SELECT dc.*, COALESCE(b.branch_name,b.name) branch_name, u.full_name closed_by_name, au.full_name approved_by_name FROM daily_closings dc JOIN branches b ON b.id=dc.branch_id JOIN users u ON u.id=dc.closed_by LEFT JOIN users au ON au.id=dc.approved_by WHERE dc.closing_date BETWEEN ? AND ? ORDER BY dc.closing_date DESC, dc.id DESC LIMIT 200');
$stmt->execute([$from,$to]);
json_response(['status'=>'success','data'=>$stmt->fetchAll()]);
