<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../helpers/response.php';

function security_headers(): void {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' https://code.jquery.com https://cdn.jsdelivr.net https://cdn.jsdelivr.net/npm/chart.js 'unsafe-inline'; style-src 'self' https://cdn.jsdelivr.net 'unsafe-inline'; img-src 'self' data: blob:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
}

function require_login(): array {
    start_secure_session();
    security_headers();
    if (empty($_SESSION['user'])) {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        if (str_contains($uri, '/api/')) json_response(['status' => 'error', 'message' => 'Login required'], 401);
        header('Location: login.php');
        exit;
    }

    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $forcedChange = !empty($_SESSION['user']['force_password_change']);
    $isAllowedDuringPasswordChange = str_contains($uri, '/change_password.php')
        || str_contains($uri, '/api/auth/change_password.php')
        || str_contains($uri, '/api/auth/logout.php')
        || str_contains($uri, '/api/auth/me.php');

    if ($forcedChange && !$isAllowedDuringPasswordChange) {
        if (str_contains($uri, '/api/')) {
            json_response(['status' => 'error', 'message' => 'Password change required', 'redirect' => 'change_password.php'], 403);
        }
        header('Location: change_password.php');
        exit;
    }

    return $_SESSION['user'];
}

function require_permission(PDO $pdo, string $permission): array {
    $user = require_login();
    if (($user['role_name'] ?? '') === 'Super Admin' || ($user['role_name'] ?? '') === 'Owner') return $user;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users u JOIN role_permissions rp ON rp.role_id=u.role_id JOIN permissions p ON p.id=rp.permission_id WHERE u.id=? AND p.name=? AND u.status="active" AND u.deleted_at IS NULL');
    $stmt->execute([(int)$user['id'], $permission]);
    if ((int)$stmt->fetchColumn() === 0) json_response(['status' => 'error', 'message' => 'Permission denied'], 403);
    return $user;
}

function require_any_permission(PDO $pdo, array $permissions): array {
    $user = require_login();
    if (($user['role_name'] ?? '') === 'Super Admin' || ($user['role_name'] ?? '') === 'Owner') return $user;
    if (!$permissions) json_response(['status' => 'error', 'message' => 'Permission denied'], 403);
    $in = implode(',', array_fill(0, count($permissions), '?'));
    $params = array_merge([(int)$user['id']], $permissions);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users u JOIN role_permissions rp ON rp.role_id=u.role_id JOIN permissions p ON p.id=rp.permission_id WHERE u.id=? AND p.name IN ($in) AND u.status='active' AND u.deleted_at IS NULL");
    $stmt->execute($params);
    if ((int)$stmt->fetchColumn() === 0) json_response(['status' => 'error', 'message' => 'Permission denied'], 403);
    return $user;
}
