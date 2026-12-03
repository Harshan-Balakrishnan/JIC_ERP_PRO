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
