<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/env.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/festival_settings_store.php';
require_once __DIR__ . '/../../app/helpers/festival_publication.php';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Vary: Origin');
$origin = trim($_SERVER['HTTP_ORIGIN'] ?? '');
$allowed = array_values(array_filter(array_map('trim', explode(',', env_value('JIC_PUBLIC_FESTIVAL_ALLOWED_ORIGINS', '') ?? '')), static fn(string $v): bool => $v !== ''));
if ($origin !== '') {
    if (!in_array($origin, $allowed, true)) json_response(['status'=>'error', 'message'=>'Origin not allowed.'], 403);
    header('Access-Control-Allow-Origin: '.$origin);
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Accept');
    header('Access-Control-Max-Age: 600');
}
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'OPTIONS') { http_response_code(204); exit; }
if ($method !== 'GET') {
    header('Allow: GET, OPTIONS');
    json_response(['status'=>'error', 'message'=>'Method not allowed.'], 405);
}
if (!env_bool('JIC_PUBLIC_FESTIVAL_ENABLED', false) || !env_bool('JIC_PUBLIC_FESTIVAL_EDGE_RATE_LIMIT_CONFIRMED', false)) {
    header('Retry-After: 60');
    json_response(['status'=>'unavailable', 'message'=>'Festival publication is not enabled.'], 503);
}
try {
    require_once __DIR__ . '/../../app/config/db.php';
    $current = festival_settings_read($pdo);
    json_response(festival_public_snapshot($current['settings'], new DateTimeImmutable('now')));
} catch (Throwable $e) {
    error_log('Festival publication unavailable: '.get_class($e));
    header('Retry-After: 60');
    json_response(['status'=>'unavailable', 'message'=>'Festival publication is unavailable.'], 503);
}
