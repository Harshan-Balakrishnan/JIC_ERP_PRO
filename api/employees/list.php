<?php
header('Content-Type: application/json'); require_once __DIR__.'/../../app/config/db.php'; require_once __DIR__.'/../../app/middleware/auth.php'; require_permission($pdo,'employees.view');
$q=trim($_GET['q']??''); $sql='SELECT id,employee_code,full_name,nic,phone,email,job_title,department,basic_salary,status FROM employees WHERE deleted_at IS NULL'; $params=[];
if($q!==''){ $sql.=' AND (full_name LIKE ? OR employee_code LIKE ? OR phone LIKE ? OR job_title LIKE ?)'; $like="%$q%"; $params=[$like,$like,$like,$like]; }
$sql.=' ORDER BY id DESC LIMIT 200'; $stmt=$pdo->prepare($sql); $stmt->execute($params); echo json_encode(['status'=>'success','data'=>$stmt->fetchAll()]);
