<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_method('POST');
$user = require_permission($pdo, 'closing.approve');
verify_csrf();
$id = (int)($_POST['closing_id'] ?? 0);
$decision = (string)($_POST['decision'] ?? 'approved');
$note = trim((string)($_POST['approval_note'] ?? ''));
if ($id <= 0 || !in_array($decision, ['approved','rejected'], true)) json_response(['status'=>'error','message'=>'Invalid approval request.'], 422);
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM daily_closings WHERE id=? FOR UPDATE');
    $stmt->execute([$id]);
    $closing = $stmt->fetch();
    if (!$closing) throw new RuntimeException('Closing not found.');
    if ($closing['status'] === 'approved') throw new RuntimeException('Approved closings are locked and cannot be changed.');
    $pdo->prepare('UPDATE daily_closings SET status=?, approved_by=?, approved_at=NOW(), approval_note=? WHERE id=?')->execute([$decision,(int)$user['id'],substr($note,0,255),$id]);
    log_activity($pdo, (int)$user['id'], 'daily_closing_'.$decision, 'Daily closing '.$decision.': '.$note, 'daily_closing', $id, 'closing', 'warning', true);
    $pdo->commit();
    json_response(['status'=>'success','message'=>'Closing '.$decision.'.']);
} catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); json_response(['status'=>'error','message'=>$e->getMessage()], 422); }
