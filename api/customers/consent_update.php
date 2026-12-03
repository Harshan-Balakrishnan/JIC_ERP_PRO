<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/control_monitoring.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_method('POST');
$user = require_permission($pdo, 'customer.consent.manage');
verify_csrf();
$id = (int)($_POST['customer_id'] ?? 0);
$sms = !empty($_POST['sms_opt_in']) ? 1 : 0;
$whatsapp = !empty($_POST['whatsapp_opt_in']) ? 1 : 0;
$marketing = !empty($_POST['marketing_opt_in']) ? 1 : 0;
$source = trim((string)($_POST['consent_source'] ?? 'staff_update'));
$optOut = !empty($_POST['opt_out']);
$reason = trim((string)($_POST['opt_out_reason'] ?? ''));
if ($id <= 0) json_response(['status'=>'error','message'=>'Customer is required.'], 422);
try {
    $pdo->beginTransaction();
    $check=$pdo->prepare('SELECT id FROM customers WHERE id=? AND deleted_at IS NULL FOR UPDATE'); $check->execute([$id]);
    if(!$check->fetchColumn()) throw new RuntimeException('Customer not found.');
    if ($optOut) {
        $pdo->prepare('UPDATE customers SET sms_opt_in=0, whatsapp_opt_in=0, marketing_opt_in=0, opt_out_at=NOW(), opt_out_reason=? WHERE id=?')->execute([substr($reason,0,255),$id]);
        foreach (['sms','whatsapp','marketing'] as $ch) $pdo->prepare('INSERT INTO customer_consent_logs (customer_id, channel, action, source, note, created_by) VALUES (?,?,?,?,?,?)')->execute([$id,$ch,'opt_out',$source,$reason,(int)$user['id']]);
        $action = 'customer_consent_opt_out';
    } else {
        $pdo->prepare('UPDATE customers SET sms_opt_in=?, whatsapp_opt_in=?, marketing_opt_in=?, consent_source=?, consent_collected_at=NOW(), consent_collected_by=?, opt_out_at=NULL, opt_out_reason=NULL WHERE id=?')->execute([$sms,$whatsapp,$marketing,substr($source,0,80),(int)$user['id'],$id]);
        foreach ([['sms',$sms],['whatsapp',$whatsapp],['marketing',$marketing]] as [$ch,$enabled]) {
            $pdo->prepare('INSERT INTO customer_consent_logs (customer_id, channel, action, source, note, created_by) VALUES (?,?,?,?,?,?)')->execute([$id,$ch,$enabled?'opt_in':'updated',$source,$enabled?'Opted in':'Not opted in',(int)$user['id']]);
        }
        $action = 'customer_consent_updated';
    }
    log_activity($pdo, (int)$user['id'], $action, 'Consent updated for customer '.$id, 'customer', $id, 'customers', 'warning', true);
    $pdo->commit();
    json_response(['status'=>'success','message'=>'Customer consent saved.']);
} catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); json_response(['status'=>'error','message'=>$e->getMessage()], 422); }
