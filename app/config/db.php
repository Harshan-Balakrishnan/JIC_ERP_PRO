<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

$host = env_value('DB_HOST', '127.0.0.1');
$port = env_value('DB_PORT', '3306');
$dbname = env_value('DB_NAME', 'pos');
$username = env_value('DB_USER', 'janushan_erp_app');
$password = env_value('DB_PASS', '');
$charset = env_value('DB_CHARSET', 'utf8mb4');
$debug = env_bool('APP_DEBUG', false);

date_default_timezone_set(env_value('APP_TIMEZONE', 'Asia/Colombo') ?: 'Asia/Colombo');

try {
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    error_log('ERP DB connection failed: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'error',
        'message' => $debug ? 'Database connection failed: ' . $e->getMessage() : 'Database connection failed',
    ]);
    exit;
}
