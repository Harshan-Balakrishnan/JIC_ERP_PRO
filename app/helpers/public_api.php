<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/response.php';

function apply_public_api_cors(string $originsEnvKey): void {
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    header('Vary: Origin');
    $origin = trim($_SERVER['HTTP_ORIGIN'] ?? '');
    $allowed = array_values(array_filter(array_map('trim', explode(',', env_value($originsEnvKey, '') ?? '')), static fn(string $v): bool => $v !== ''));

    if ($origin !== '') {
        if (!in_array($origin, $allowed, true)) {
            json_response(['status' => 'error', 'message' => 'Origin not allowed.'], 403);
        }
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Accept, Authorization, Content-Type, X-JIC-Channel');
        header('Access-Control-Max-Age: 600');
    }

    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}


function public_api_json_body(int $maxBytes = 65536): array {
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($contentType !== 'application/json') {
        json_response(['status' => 'error', 'message' => 'Content-Type must be application/json.'], 415);
    }
    $length = filter_var($_SERVER['CONTENT_LENGTH'] ?? null, FILTER_VALIDATE_INT);
    if ($length !== false && $length !== null && $length > $maxBytes) {
        json_response(['status' => 'error', 'message' => 'Request body is too large.'], 413);
    }
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if (!is_string($raw) || strlen($raw) > $maxBytes) {
        json_response(['status' => 'error', 'message' => 'Request body is too large or unavailable.'], 413);
    }
    $trimmed = ltrim($raw);
    if ($trimmed === '' || $trimmed[0] !== '{') {
        json_response(['status' => 'error', 'message' => 'A JSON object is required.'], 400);
    }
    $decoded = json_decode($raw, true, 32);
    if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
        json_response(['status' => 'error', 'message' => 'Invalid JSON request.'], 400);
    }
    return $decoded;
}

function require_public_order_channel(): string {
    $channel = strtolower(trim($_SERVER['HTTP_X_JIC_CHANNEL'] ?? ''));
    if (!in_array($channel, ['website', 'android'], true)) {
        json_response(['status' => 'error', 'message' => 'A valid client channel is required.'], 400);
    }
    return $channel;
}

function require_public_order_identity(string $channel): array {
    $projects = firebase_allowed_project_ids();
    if (!$projects) throw new RuntimeException('Customer identity providers are not configured.');
    $identity = firebase_identity_from_authorization($_SERVER['HTTP_AUTHORIZATION'] ?? null, $projects);
    $envKey = $channel === 'website' ? 'JIC_FIREBASE_WEBSITE_PROJECT_ID' : 'JIC_FIREBASE_ANDROID_PROJECT_ID';
    $expectedProject = trim(env_value($envKey, '') ?? '');
    if ($expectedProject === '' || $identity['project_id'] !== $expectedProject) {
        throw new RuntimeException('Customer identity does not match the requested client channel.');
    }
    return $identity;
}

function require_public_order_api_enabled(): void {
    if (!env_bool('JIC_PUBLIC_ORDER_API_ENABLED', false) ||
        !env_bool('JIC_PUBLIC_ORDER_EDGE_RATE_LIMIT_CONFIRMED', false)) {
        header('Retry-After: 60');
        json_response(['status' => 'unavailable', 'message' => 'Online ordering is not enabled yet.'], 503);
    }
}
