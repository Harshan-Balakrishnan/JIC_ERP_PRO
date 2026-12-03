<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_permission($pdo, 'reports.view');
require_method('GET');
$today = date('Y-m-d');
$totalBranches = (int)$pdo->query("SELECT COUNT(*) FROM branches WHERE deleted_at IS NULL AND status='active'")->fetchColumn();
$activeVans = (int)$pdo->query("SELECT COUNT(*) FROM vans WHERE deleted_at IS NULL AND status='active'")->fetchColumn();
$stmt = $pdo->prepare('SELECT COALESCE(SUM(cash_sales + card_sales + online_sales),0) AS sales, COALESCE(SUM(expenses),0) AS expenses FROM van_collections WHERE deleted_at IS NULL AND business_date = ?');
$stmt->execute([$today]);
$todayRow = $stmt->fetch();
$stmt = $pdo->query('SELECT vc.*, v.van_code FROM van_collections vc INNER JOIN vans v ON v.id = vc.van_id WHERE vc.deleted_at IS NULL ORDER BY vc.business_date DESC, vc.id DESC LIMIT 20');
json_response(['status'=>'success','kpis'=>['total_branches'=>$totalBranches,'active_vans'=>$activeVans,'today_van_sales'=>(float)$todayRow['sales'],'today_expenses'=>(float)$todayRow['expenses']],'collections'=>$stmt->fetchAll()]);
