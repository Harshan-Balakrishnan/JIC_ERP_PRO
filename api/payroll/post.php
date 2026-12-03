<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/accounting.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/middleware/auth.php';

require_method('POST');
$user = require_permission($pdo, 'payroll.manage');
verify_csrf();

$payload = request_payload();
$runId = (int)($payload['payroll_run_id'] ?? 0);
if ($runId <= 0) json_response(['status' => 'error', 'message' => 'Invalid payroll run.'], 422);

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM payroll_runs WHERE id=? FOR UPDATE');
    $stmt->execute([$runId]);
    $run = $stmt->fetch();
    if (!$run) throw new RuntimeException('Payroll run not found.');
    if (($run['status'] ?? '') === 'paid' || (int)($run['accounting_posted'] ?? 0) === 1) {
        throw new RuntimeException('Payroll run is already posted.');
    }
    $total = (float)$run['net_total'];
    if ($total <= 0) throw new RuntimeException('Payroll total is zero.');

    post_payroll_accounting($pdo, $runId, $run['branch_id'] !== null ? (int)$run['branch_id'] : null, $total, (int)$user['id']);

    $upd = $pdo->prepare('UPDATE payroll_runs SET status="paid", accounting_posted=1, accounting_posted_at=NOW(), paid_by=?, paid_at=NOW() WHERE id=?');
    $upd->execute([(int)$user['id'], $runId]);
    log_activity($pdo, (int)$user['id'], 'payroll_posted', 'Payroll run posted to accounting', 'payroll_run', $runId);
    $pdo->commit();
    json_response(['status' => 'success', 'message' => 'Payroll posted to accounting.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_response(['status' => 'error', 'message' => $e->getMessage()], 400);
}
