<?php
header('Content-Type: application/json'); require_once __DIR__.'/../../app/config/db.php'; require_once __DIR__.'/../../app/middleware/auth.php'; require_permission($pdo,'attendance.view');
$date=trim($_GET['date']??date('Y-m-d')); if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)){$date=date('Y-m-d');}
$stmt=$pdo->prepare('SELECT a.attendance_date,a.check_in,a.check_out,a.status,e.full_name,e.employee_code FROM attendance a JOIN employees e ON e.id=a.employee_id WHERE a.attendance_date=? ORDER BY e.full_name');$stmt->execute([$date]); echo json_encode(['status'=>'success','data'=>$stmt->fetchAll()]);
