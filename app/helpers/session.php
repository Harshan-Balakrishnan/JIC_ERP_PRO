<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

function start_secure_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;

    $forceHttps = env_bool('APP_FORCE_HTTPS', false);
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', (string)env_int('SESSION_ABSOLUTE_TIMEOUT', 28800));
    if ($forceHttps || $isHttps) ini_set('session.cookie_secure', '1');

    session_name('JANUSHAN_ERP_PRO');
    session_start();

    $now = time();
    if (empty($_SESSION['initiated'])) {
        session_regenerate_id(true);
        $_SESSION['initiated'] = true;
        $_SESSION['created_at'] = $now;
        $_SESSION['last_activity_at'] = $now;
    }

    $idle = env_int('SESSION_IDLE_TIMEOUT', 1800);
    $absolute = env_int('SESSION_ABSOLUTE_TIMEOUT', 28800);
    if (!empty($_SESSION['user'])) {
        if (($now - (int)($_SESSION['last_activity_at'] ?? $now)) > $idle || ($now - (int)($_SESSION['created_at'] ?? $now)) > $absolute) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
            }
            session_destroy();
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Session expired. Please login again.']);
            exit;
        }
        $_SESSION['last_activity_at'] = $now;
    }
}

function csrf_token(): string {
    start_secure_session();
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void {
    start_secure_session();
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($token === '') {
        $json = json_decode(file_get_contents('php://input'), true);
        if (is_array($json)) $token = $json['csrf_token'] ?? '';
    }
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', (string)$token)) {
        http_response_code(419);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Security token expired. Refresh and try again.']);
        exit;
    }
}

function current_user(): ?array {
    start_secure_session();
    return $_SESSION['user'] ?? null;
}
