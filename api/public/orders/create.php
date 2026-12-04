<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/helpers/response.php';
require_once __DIR__ . '/../../../app/helpers/public_api.php';
require_once __DIR__ . '/../../../app/helpers/firebase_identity.php';
require_once __DIR__ . '/../../../app/helpers/online_orders.php';

apply_public_api_cors('JIC_PUBLIC_ORDER_ALLOWED_ORIGINS');
require_method('POST');
require_public_order_api_enabled();
$channel = require_public_order_channel();

try {
    $identity = require_public_order_identity($channel);
    $payload = public_api_json_body(65536);
    $intent = online_order_normalize_intent($payload);
    $mapping = read_private_catalogue_json(env_value('JIC_PUBLIC_CATALOGUE_MAPPING_FILE', '') ?? '');
    $bindings = read_private_catalogue_json(env_value('JIC_PUBLIC_ORDER_BINDINGS_FILE', '') ?? '');
    $resolved = online_order_resolve_items($channel, $intent, $mapping, $bindings);
    $holdMinutes = env_int('JIC_ONLINE_ORDER_HOLD_MINUTES', 15);
    // Open the ERP database only after preflight, feature gates, identity and payload checks.
    require_once __DIR__ . '/../../../app/config/db.php';
    $result = online_order_create($pdo, $identity, $channel, $intent, $resolved, $holdMinutes);
    json_response(['status' => 'success', 'order' => $result], !empty($result['duplicate']) ? 200 : 201);
} catch (InvalidArgumentException $e) {
    json_response(['status' => 'error', 'message' => $e->getMessage()], 422);
} catch (RuntimeException $e) {
    $message = $e->getMessage();
    $lowerMessage = strtolower($message);
    $status = str_contains($lowerMessage, 'temporarily unavailable') ? 503 :
        ((str_contains($lowerMessage, 'login') || str_contains($lowerMessage, 'identity')) ? 401 : 409);
    json_response(['status' => 'error', 'message' => $message], $status);
} catch (Throwable $e) {
    error_log('Online order creation failed: ' . get_class($e));
    json_response(['status' => 'error', 'message' => 'Order could not be placed. Please retry with the same request ID or contact the shop.'], 503);
}
