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
$user = require_permission($pdo, 'closing.manage');
verify_csrf();
$branchId = (int)($_POST['branch_id'] ?? ($user['branch_id'] ?? 0));
$date = cm_date((string)($_POST['closing_date'] ?? date('Y-m-d')));
$openingCash = (float)($_POST['opening_cash'] ?? 0);
$actualCash = (float)($_POST['actual_cash'] ?? -1);
$notes = trim((string)($_POST['notes'] ?? ''));
if ($branchId <= 0 || $openingCash < 0 || $actualCash < 0) json_response(['status'=>'error','message'=>'Branch, opening cash, and actual cash are required.'], 422);
try {
    $pdo->beginTransaction();
    $exists = $pdo->prepare('SELECT id, status FROM daily_closings WHERE branch_id=? AND closing_date=? FOR UPDATE');
    $exists->execute([$branchId, $date]);
    if ($row = $exists->fetch()) throw new RuntimeException('This branch/date is already closed. Duplicate closings are not allowed.');
    $totals = daily_closing_totals($pdo, $branchId, $date);
    $expected = expected_cash($openingCash, $totals['cash_sales'], $totals['expenses_paid'], $totals['refunds_paid']);
    $variance = cm_money($actualCash - $expected);
    $stmt = $pdo->prepare('INSERT INTO daily_closings (branch_id, closing_date, opening_cash, cash_sales, card_sales, online_sales, refunds_paid, expenses_paid, expected_cash, actual_cash, variance, status, closed_by, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,"closed",?,?)');
    $stmt->execute([$branchId,$date,cm_money($openingCash),$totals['cash_sales'],$totals['card_sales'],$totals['online_sales'],$totals['refunds_paid'],$totals['expenses_paid'],$expected,cm_money($actualCash),$variance,(int)$user['id'],substr($notes,0,255)]);
    $closingId = (int)$pdo->lastInsertId();
    alert_cash_variance_if_needed($pdo, 'daily_closing', $closingId, $branchId, $variance, (int)$user['id']);
    log_activity($pdo, (int)$user['id'], 'daily_closing_created', 'Daily closing '.$date.' variance Rs. '.number_format($variance,2), 'daily_closing', $closingId, 'closing', abs($variance)>0?'warning':'notice', true);
    $pdo->commit();
    json_response(['status'=>'success','message'=>'Daily closing created.','closing_id'=>$closingId,'expected_cash'=>$expected,'variance'=>$variance]);
} catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); json_response(['status'=>'error','message'=>$e->getMessage()], 422); }
