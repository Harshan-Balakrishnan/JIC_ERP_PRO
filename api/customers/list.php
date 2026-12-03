<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_method('GET');
require_permission($pdo, 'customers.view');
$q=trim($_GET['q'] ?? '');
$where='deleted_at IS NULL';
$params=[];
if($q!==''){
  $where.=' AND (full_name LIKE ? OR phone LIKE ? OR customer_code LIKE ? OR email LIKE ?)';
  $like="%$q%";
  $params=[$like,$like,$like,$like];
}
$cols = $pdo->query('SHOW COLUMNS FROM customers')->fetchAll(PDO::FETCH_COLUMN);
$consentSelect = in_array('sms_opt_in',$cols,true) ? ', sms_opt_in, whatsapp_opt_in, marketing_opt_in, consent_source, consent_collected_at, opt_out_at, opt_out_reason' : ', 0 sms_opt_in, 0 whatsapp_opt_in, 0 marketing_opt_in, NULL consent_source, NULL consent_collected_at, NULL opt_out_at, NULL opt_out_reason';
$stmt=$pdo->prepare("SELECT id, customer_code, full_name, phone, email, loyalty_points, total_spent, visit_count, last_purchase_at, status $consentSelect FROM customers WHERE $where ORDER BY id DESC LIMIT 100");
$stmt->execute($params);
json_response(['status'=>'success','data'=>$stmt->fetchAll()]);
