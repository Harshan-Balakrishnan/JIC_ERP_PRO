<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/env.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/public_catalogue.php';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Vary: Origin');

$origin = trim($_SERVER['HTTP_ORIGIN'] ?? '');
$allowedOrigins = array_values(array_filter(array_map(
    'trim',
    explode(',', env_value('JIC_PUBLIC_CATALOGUE_ALLOWED_ORIGINS', '') ?? '')
), static fn(string $value): bool => $value !== ''));

if ($origin !== '') {
    if (!in_array($origin, $allowedOrigins, true)) {
        json_response(['status' => 'error', 'message' => 'Origin not allowed.'], 403);
    }
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Accept, If-None-Match');
    header('Access-Control-Max-Age: 600');
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($method !== 'GET') {
    header('Allow: GET, OPTIONS');
    json_response(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

if (!env_bool('JIC_PUBLIC_CATALOGUE_ENABLED', false) ||
    !env_bool('JIC_PUBLIC_CATALOGUE_EDGE_RATE_LIMIT_CONFIRMED', false)) {
    header('Retry-After: 60');
    json_response(['status' => 'unavailable', 'message' => 'Public catalogue is not enabled.'], 503);
}

try {
    $mappingPath = env_value('JIC_PUBLIC_CATALOGUE_MAPPING_FILE', '') ?? '';
    $bindingsPath = env_value('JIC_PUBLIC_CATALOGUE_BINDINGS_FILE', '') ?? '';
    $mapping = read_private_catalogue_json($mappingPath);
    $bindings = read_private_catalogue_json($bindingsPath);

    require_once __DIR__ . '/../../app/config/db.php';
    $businessDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Colombo')))->format('Y-m-d');

    // Read-only transaction: no order, payment, stock or audit writes.
    $pdo->exec('SET TRANSACTION READ ONLY');
    $pdo->beginTransaction();
    $publication = build_public_catalogue_publication($pdo, $businessDate, $mapping, $bindings);
    $pdo->commit();

    json_response($publication);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Public catalogue generation failed: ' . get_class($e));
    header('Retry-After: 60');
    json_response(['status' => 'unavailable', 'message' => 'Catalogue temporarily unavailable.'], 503);
}
