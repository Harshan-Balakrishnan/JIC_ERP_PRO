<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/control_monitoring.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_method('POST');
$user = require_permission($pdo, 'shifts.close_own');
verify_csrf();
$shiftId = (int)($_POST['shift_id'] ?? 0);
$actualCash = (float)($_POST['actual_cash'] ?? -1);
$notes = trim((string)($_POST['notes'] ?? ''));
if ($shiftId <= 0 || $actualCash < 0) json_response(['status'=>'error','message'=>'Shift and valid actual cash are required.'], 422);
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM cashier_shifts WHERE id=? FOR UPDATE');
    $stmt->execute([$shiftId]);
    $shift = $stmt->fetch();
    if (!$shift) throw new RuntimeException('Shift not found.');
    if ($shift['status'] !== 'open') throw new RuntimeException('Only open shifts can be closed.');
    if ((int)$shift['cashier_id'] !== (int)$user['id'] && !cm_user_can_manage_all_shifts($user)) throw new RuntimeException('You can only close your own shift.');
    $totals = shift_totals($pdo, $shiftId, (int)$shift['cashier_id'], (int)$shift['branch_id'], (string)$shift['opened_at']);
    $expected = expected_cash((float)$shift['opening_cash'], $totals['cash_sales'], $totals['expenses_paid'], $totals['refunds_paid']);
    $variance = cm_money($actualCash - $expected);
    $upd = $pdo->prepare('UPDATE cashier_shifts SET closed_at=NOW(), cash_sales=?, card_sales=?, online_sales=?, refunds_paid=?, expenses_paid=?, expected_cash=?, actual_cash=?, variance=?, status="closed", closed_by=?, notes=? WHERE id=?');
    $upd->execute([$totals['cash_sales'],$totals['card_sales'],$totals['online_sales'],$totals['refunds_paid'],$totals['expenses_paid'],$expected,cm_money($actualCash),$variance,(int)$user['id'],substr($notes,0,255),$shiftId]);
    alert_cash_variance_if_needed($pdo, 'cashier_shift', $shiftId, (int)$shift['branch_id'], $variance, (int)$user['id']);
    log_activity($pdo, (int)$user['id'], 'shift_closed', 'Shift '.$shift['shift_no'].' closed. Variance Rs. '.number_format($variance,2), 'cashier_shift', $shiftId, 'shifts', abs($variance)>0?'warning':'notice', true);
    $pdo->commit();
    json_response(['status'=>'success','message'=>'Shift closed successfully.','expected_cash'=>$expected,'variance'=>$variance]);
} catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); json_response(['status'=>'error','message'=>$e->getMessage()], 422); }
