<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_method('POST');
$user = require_permission($pdo, 'alerts.manage');
verify_csrf();
$id = (int)($_POST['alert_id'] ?? 0);
$action = $_POST['action'] ?? 'acknowledge';
if ($id <= 0 || !in_array($action, ['acknowledge','resolve','dismiss'], true)) json_response(['status'=>'error','message'=>'Invalid alert action.'], 422);
if ($action === 'acknowledge') $sql = 'UPDATE system_alerts SET status="acknowledged", acknowledged_by=?, acknowledged_at=NOW() WHERE id=? AND status="open"';
elseif ($action === 'resolve') $sql = 'UPDATE system_alerts SET status="resolved", resolved_by=?, resolved_at=NOW() WHERE id=? AND status IN ("open","acknowledged")';
else $sql = 'UPDATE system_alerts SET status="dismissed", resolved_by=?, resolved_at=NOW() WHERE id=? AND status<>"resolved"';
$stmt = $pdo->prepare($sql); $stmt->execute([(int)$user['id'],$id]);
log_activity($pdo, (int)$user['id'], 'alert_'.$action, 'Alert '.$action, 'system_alert', $id, 'alerts', 'notice', true);
json_response(['status'=>'success','message'=>'Alert updated.']);
