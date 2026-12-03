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
$type = $_POST['backup_type'] ?? 'database';
$status = $_POST['status'] ?? 'success';
$note = trim((string)($_POST['note'] ?? ''));
if (!in_array($type,['database','files','full'],true) || !in_array($status,['success','failed'],true)) json_response(['status'=>'error','message'=>'Invalid backup status.'], 422);
$stmt = $pdo->prepare('INSERT INTO backup_status_logs (backup_type, status, note, created_by) VALUES (?,?,?,?)');
$stmt->execute([$type,$status,substr($note,0,255),(int)$user['id']]);
log_activity($pdo, (int)$user['id'], 'backup_status_recorded', 'Backup status '.$status.' for '.$type, 'backup_status', (int)$pdo->lastInsertId(), 'backup', $status==='failed'?'critical':'notice', true);
json_response(['status'=>'success','message'=>'Backup status recorded.']);
