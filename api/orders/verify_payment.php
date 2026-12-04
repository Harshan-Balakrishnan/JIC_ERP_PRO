<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/online_orders.php';
require_once __DIR__ . '/../../app/middleware/auth.php';

require_method('POST');
$user = require_permission($pdo, 'orders.verify_payment');
verify_csrf();
$payload = request_payload();
$orderId = filter_var($payload['order_id'] ?? null, FILTER_VALIDATE_INT);
$amountMinor = filter_var($payload['amount_minor'] ?? null, FILTER_VALIDATE_INT);
$reference = is_string($payload['bank_reference'] ?? null) ? $payload['bank_reference'] : '';
if ($orderId === false || $orderId <= 0 || $amountMinor === false || $amountMinor <= 0) {
    json_response(['status' => 'error', 'message' => 'Invalid payment verification request.'], 422);
}

try {
    $scope = $pdo->prepare('SELECT branch_id FROM online_orders WHERE id=?');
    $scope->execute([$orderId]);
    $branchId = $scope->fetchColumn();
    if (!$branchId) json_response(['status' => 'error', 'message' => 'Order not found.'], 404);
    if (!in_array(($user['role_name'] ?? ''), ['Owner', 'Super Admin'], true) &&
        (int)($user['branch_id'] ?? 0) !== (int)$branchId) {
        json_response(['status' => 'error', 'message' => 'You cannot verify payments for this branch.'], 403);
    }

    $result = online_order_verify_bank_payment($pdo, $orderId, $reference, $amountMinor, (int)$user['id']);
    json_response(['status' => 'success', 'payment' => $result]);
} catch (InvalidArgumentException $e) {
    json_response(['status' => 'error', 'message' => $e->getMessage()], 422);
} catch (RuntimeException $e) {
    json_response(['status' => 'error', 'message' => $e->getMessage()], 409);
} catch (Throwable $e) {
    error_log('Online payment verification failed: ' . get_class($e));
    json_response(['status' => 'error', 'message' => 'Payment verification could not be completed.'], 503);
}
