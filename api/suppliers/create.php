<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
$user=require_permission($pdo, 'suppliers.create');
require_method('POST'); verify_csrf();
$name=trim($_POST['supplier_name'] ?? '');
$phone=trim($_POST['phone'] ?? '');
$email=trim($_POST['email'] ?? '');
$contact=trim($_POST['contact_person'] ?? '');
$address=trim($_POST['address'] ?? '');
$opening=(float)($_POST['opening_balance'] ?? 0);
if ($name==='') { echo json_encode(['status'=>'error','message'=>'Supplier name is required']); exit; }
if ($email!=='' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { echo json_encode(['status'=>'error','message'=>'Invalid email address']); exit; }
try{
  $pdo->beginTransaction();
  $tempCode='SUP-TMP-'.date('YmdHis').'-'.random_int(1000,9999);
  $stmt=$pdo->prepare('INSERT INTO suppliers (supplier_code,supplier_name,contact_person,phone,email,address,opening_balance,current_balance,created_by) VALUES (?,?,?,?,?,?,?,?,?)');
  $stmt->execute([$tempCode,$name,$contact,$phone,$email,$address,$opening,$opening,$user['id']]);
  $id=(int)$pdo->lastInsertId();
  $code='SUP-'.str_pad((string)$id,6,'0',STR_PAD_LEFT);
  $pdo->prepare('UPDATE suppliers SET supplier_code=? WHERE id=?')->execute([$code,$id]);
  $pdo->commit();
  echo json_encode(['status'=>'success','message'=>'Supplier added successfully','supplier_code'=>$code]);
}catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); echo json_encode(['status'=>'error','message'=>'Supplier save failed']); }
