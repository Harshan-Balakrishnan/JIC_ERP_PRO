<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_method('POST');
$user = require_permission($pdo, 'alerts.manage');
verify_csrf();
$count = generate_low_stock_alerts($pdo, (int)$user['id']);
generate_backup_alert_if_needed($pdo, (int)$user['id']);
log_activity($pdo, (int)$user['id'], 'alerts_generated', 'Operational alerts generated manually. Low stock scanned: '.$count, 'system_alert', null, 'alerts', 'notice', true);
json_response(['status'=>'success','message'=>'Operational alerts generated.','low_stock_scanned'=>$count]);
