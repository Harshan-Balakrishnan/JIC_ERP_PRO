<?php
header('Content-Type: application/json');
require_once __DIR__.'/../../app/config/db.php';
require_once __DIR__.'/../../app/helpers/session.php';
require_once __DIR__.'/../../app/middleware/auth.php';
require_once __DIR__.'/../../app/helpers/response.php';
require_once __DIR__.'/../../app/helpers/audit.php';
$user=require_permission($pdo,'employees.create'); require_method('POST'); verify_csrf();
$full=trim($_POST['full_name']??''); $nic=trim($_POST['nic']??''); $phone=trim($_POST['phone']??''); $email=trim($_POST['email']??''); $job=trim($_POST['job_title']??''); $dept=trim($_POST['department']??'Retail Shop'); $join=trim($_POST['joining_date']??''); $salary=(float)($_POST['basic_salary']??0);
$allowed=['Factory','Retail Shop','Mobile Van','Office','Management'];
if($full===''||$job===''||$join===''){echo json_encode(['status'=>'error','message'=>'Name, job title and joining date are required']);exit;}
if(!in_array($dept,$allowed,true)){echo json_encode(['status'=>'error','message'=>'Invalid department']);exit;}
if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)){echo json_encode(['status'=>'error','message'=>'Invalid email']);exit;}
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$join)){echo json_encode(['status'=>'error','message'=>'Invalid joining date']);exit;}
try{
  $pdo->beginTransaction();
  $tempCode='EMP-TMP-'.date('YmdHis').'-'.random_int(1000,9999);
  $stmt=$pdo->prepare('INSERT INTO employees (employee_code,full_name,nic,phone,email,job_title,department,joining_date,basic_salary,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)');
  $stmt->execute([$tempCode,$full,$nic,$phone,$email,$job,$dept,$join,$salary,$user['id']]);
  $id=(int)$pdo->lastInsertId();
  $code='EMP-'.str_pad((string)$id,6,'0',STR_PAD_LEFT);
  $pdo->prepare('UPDATE employees SET employee_code=? WHERE id=?')->execute([$code,$id]);
  log_activity($pdo,(int)$user['id'],'employee_created',$code.' '.$full,'employee',$id);
  $pdo->commit();
  echo json_encode(['status'=>'success','message'=>'Employee saved successfully','employee_code'=>$code]);
}catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); echo json_encode(['status'=>'error','message'=>'Employee save failed']); }
