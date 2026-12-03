<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/control_monitoring.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_method('POST');
$user = require_permission($pdo, 'customers.export_phone');
verify_csrf();
$stmt = $pdo->query('SELECT id, customer_code, full_name, phone, sms_opt_in, whatsapp_opt_in, marketing_opt_in FROM customers WHERE '.eligible_customer_phone_filter_sql().' ORDER BY full_name');
$rows = $stmt->fetchAll();
foreach ($rows as $row) {
    $pdo->prepare('INSERT INTO customer_consent_logs (customer_id, channel, action, source, note, created_by) VALUES (?,?,?,?,?,?)')->execute([(int)$row['id'],'phone_export','exported','erp_export','Eligible customer number exported',(int)$user['id']]);
}
log_activity($pdo, (int)$user['id'], 'customer_phone_export', 'Exported '.count($rows).' eligible customer phone numbers', 'customer', null, 'customers', 'critical', true);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="customer_phone_export_opted_in_'.date('Ymd_His').'.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['customer_code','full_name','phone','sms_opt_in','whatsapp_opt_in','marketing_opt_in']);
foreach ($rows as $r) fputcsv($out, [$r['customer_code'],$r['full_name'],$r['phone'],$r['sms_opt_in'],$r['whatsapp_opt_in'],$r['marketing_opt_in']]);
fclose($out); exit;
