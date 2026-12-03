<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
$user=require_permission($pdo, 'customers.create');
require_method('POST'); verify_csrf();
$full=trim($_POST['full_name'] ?? '');
$phone=trim($_POST['phone'] ?? '');
$email=trim($_POST['email'] ?? '');
$address=trim($_POST['address'] ?? '');
$birthday=trim($_POST['birthday'] ?? '');
$sms=!empty($_POST['sms_opt_in'])?1:0;
$whatsapp=!empty($_POST['whatsapp_opt_in'])?1:0;
$marketing=!empty($_POST['marketing_opt_in'])?1:0;
$source=trim($_POST['consent_source'] ?? 'customer_form');
if ($full==='') json_response(['status'=>'error','message'=>'Customer name is required'], 422);
if ($email!=='' && !filter_var($email, FILTER_VALIDATE_EMAIL)) json_response(['status'=>'error','message'=>'Invalid email address'], 422);
if ($birthday!=='' && !preg_match('/^\d{4}-\d{2}-\d{2}$/',$birthday)) json_response(['status'=>'error','message'=>'Invalid birthday format'], 422);
try{
  $pdo->beginTransaction();
  $tempCode='CUS-TMP-'.date('YmdHis').'-'.random_int(1000,9999);
  $hasConsentCols = in_array('sms_opt_in', $pdo->query('SHOW COLUMNS FROM customers')->fetchAll(PDO::FETCH_COLUMN), true);
  if ($hasConsentCols) {
    $stmt=$pdo->prepare('INSERT INTO customers (customer_code, full_name, phone, email, address, birthday, sms_opt_in, whatsapp_opt_in, marketing_opt_in, consent_source, consent_collected_at, consent_collected_by, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),?,?)');
    $stmt->execute([$tempCode,$full,$phone,$email,$address,$birthday ?: null,$sms,$whatsapp,$marketing,substr($source,0,80),(int)$user['id'],(int)$user['id']]);
  } else {
    $stmt=$pdo->prepare('INSERT INTO customers (customer_code, full_name, phone, email, address, birthday, created_by) VALUES (?,?,?,?,?,?,?)');
    $stmt->execute([$tempCode,$full,$phone,$email,$address,$birthday ?: null,(int)$user['id']]);
  }
  $id=(int)$pdo->lastInsertId();
  $code='CUS-'.str_pad((string)$id,6,'0',STR_PAD_LEFT);
  $pdo->prepare('UPDATE customers SET customer_code=? WHERE id=?')->execute([$code,$id]);
  if ($hasConsentCols && ($sms || $whatsapp || $marketing)) {
    foreach ([['sms',$sms],['whatsapp',$whatsapp],['marketing',$marketing]] as [$ch,$enabled]) {
      if ($enabled) $pdo->prepare('INSERT INTO customer_consent_logs (customer_id, channel, action, source, note, created_by) VALUES (?,?,?,?,?,?)')->execute([$id,$ch,'opt_in',$source,'Consent captured at customer creation',(int)$user['id']]);
    }
  }
  log_activity($pdo, (int)$user['id'], 'customer_created', 'Customer '.$code.' created', 'customer', $id, 'customers', 'info', false);
  $pdo->commit();
  json_response(['status'=>'success','message'=>'Customer added successfully','customer_code'=>$code]);
}catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); json_response(['status'=>'error','message'=>'Customer save failed: '.$e->getMessage()], 422); }
