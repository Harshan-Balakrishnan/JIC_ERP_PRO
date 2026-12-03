<?php
header('Content-Type: application/json'); require_once __DIR__.'/../../app/config/db.php'; require_once __DIR__.'/../../app/middleware/auth.php'; require_permission($pdo,'payroll.view');
$stmt=$pdo->query('SELECT id,payroll_month,status,total_basic,total_allowance,total_overtime,total_deduction,net_total,created_at FROM payroll_runs ORDER BY payroll_month DESC,id DESC LIMIT 60'); echo json_encode(['status'=>'success','data'=>$stmt->fetchAll()]);
