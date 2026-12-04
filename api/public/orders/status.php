<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/helpers/response.php';
require_once __DIR__ . '/../../../app/helpers/public_api.php';
require_once __DIR__ . '/../../../app/helpers/firebase_identity.php';
require_once __DIR__ . '/../../../app/helpers/online_orders.php';

apply_public_api_cors('JIC_PUBLIC_ORDER_ALLOWED_ORIGINS');
require_method('GET');
require_public_order_api_enabled();
$channel = require_public_order_channel();

try {
    $identity = require_public_order_identity($channel);
    $orderNo = trim((string)($_GET['orderNo'] ?? ''));
    if (!preg_match('/^JIC-ON-[0-9]{12}-[0-9]{4}$/D', $orderNo)) {
        json_response(['status' => 'error', 'message' => 'A valid order number is required.'], 422);
    }
    // Open the ERP database only after CORS, feature-gate and identity checks.
    require_once __DIR__ . '/../../../app/config/db.php';
    $order = online_order_customer_status($pdo, $identity, $orderNo);
    json_response(['status' => 'success', 'order' => $order]);
} catch (RuntimeException $e) {
    $message = $e->getMessage();
    $lowerMessage = strtolower($message);
    $statusCode = str_contains($lowerMessage, 'temporarily unavailable') ? 503 :
        ((str_contains($lowerMessage, 'login') || str_contains($lowerMessage, 'identity')) ? 401 : 404);
    json_response(['status' => 'error', 'message' => $statusCode === 404 ? 'Order not found.' : $message], $statusCode);
} catch (Throwable $e) {
    error_log('Online order status lookup failed: ' . get_class($e));
    json_response(['status' => 'error', 'message' => 'Order status is temporarily unavailable.'], 503);
}
