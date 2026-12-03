<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/security.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_once __DIR__ . '/../../app/helpers/response.php';

require_method('POST');
verify_csrf();

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
if ($username === '' || $password === '') json_response(['status'=>'error','message'=>'Username and password required'], 422);

rate_limit_login($pdo, $username);

$stmt = $pdo->prepare('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.username=? AND u.deleted_at IS NULL LIMIT 1');
$stmt->execute([$username]);
$user = $stmt->fetch();

if (!$user || $user['status'] !== 'active' || !password_verify($password, $user['password_hash'])) {
    record_login_attempt($pdo, $username, false, $user['id'] ?? null);
    if ($user) log_activity($pdo, (int)$user['id'], 'login_failed', 'Failed login attempt for '.$username, 'user', (int)$user['id'], 'security', 'critical', true);
    create_system_alert($pdo, 'failed_login', 'warning', 'Failed login attempt', 'Failed login for username: '.substr($username,0,80), null, 'users', $user['id'] ?? null, $user['id'] ?? null);
    json_response(['status'=>'error','message'=>'Invalid username or password'], 401);
}

session_regenerate_id(true);
$_SESSION['user'] = [
    'id'=>(int)$user['id'],
    'username'=>$user['username'],
    'full_name'=>$user['full_name'],
    'role_id'=>(int)$user['role_id'],
    'role_name'=>$user['role_name'],
    'branch_id'=>$user['branch_id'] !== null ? (int)$user['branch_id'] : null,
    'force_password_change'=>!empty($user['force_password_change']),
];
$_SESSION['created_at'] = time();
$_SESSION['last_activity_at'] = time();

$pdo->prepare('UPDATE users SET last_login_at=NOW(), failed_login_count=0 WHERE id=?')->execute([(int)$user['id']]);
record_login_attempt($pdo, $username, true, (int)$user['id']);
log_activity($pdo, (int)$user['id'], 'login_success', 'User logged in');
$redirect = !empty($user['force_password_change']) ? 'change_password.php' : 'dashboard.php';
json_response(['status'=>'success','message'=>'Login successful','redirect'=>$redirect,'force_password_change'=>!empty($user['force_password_change'])]);
