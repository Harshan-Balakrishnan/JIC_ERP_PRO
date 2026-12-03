<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/control_monitoring.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_method('POST');
$user = require_permission($pdo, 'shifts.open');
verify_csrf();
$branchId = (int)($_POST['branch_id'] ?? ($user['branch_id'] ?? 0));
$openingCash = (float)($_POST['opening_cash'] ?? 0);
if ($branchId <= 0 || $openingCash < 0) json_response(['status'=>'error','message'=>'Branch and valid opening cash are required.'], 422);
try {
    $pdo->beginTransaction();
    if (active_shift_for_user($pdo, (int)$user['id'])) throw new RuntimeException('You already have an open shift. Close it before opening another.');
    $branch = $pdo->prepare('SELECT id FROM branches WHERE id=? AND deleted_at IS NULL'); $branch->execute([$branchId]);
    if (!$branch->fetchColumn()) throw new RuntimeException('Branch not found.');
    $shiftNo = 'SH-' . date('Ymd-His') . '-' . random_int(100,999);
    $stmt = $pdo->prepare('INSERT INTO cashier_shifts (shift_no, branch_id, cashier_id, opening_cash, expected_cash) VALUES (?,?,?,?,?)');
    $stmt->execute([$shiftNo, $branchId, (int)$user['id'], cm_money($openingCash), cm_money($openingCash)]);
    $shiftId = (int)$pdo->lastInsertId();
    log_activity($pdo, (int)$user['id'], 'shift_opened', 'Shift '.$shiftNo.' opened with Rs. '.number_format($openingCash,2), 'cashier_shift', $shiftId, 'shifts', 'notice', true);
    $pdo->commit();
    json_response(['status'=>'success','message'=>'Shift opened successfully.','shift_id'=>$shiftId,'shift_no'=>$shiftNo]);
} catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); json_response(['status'=>'error','message'=>$e->getMessage()], 422); }
