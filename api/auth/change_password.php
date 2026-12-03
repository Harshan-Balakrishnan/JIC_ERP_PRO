<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/response.php';

$user = require_login();
require_method('POST');
verify_csrf();

$currentPassword = $_POST['current_password'] ?? '';
$newPassword = $_POST['new_password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';

if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
    json_response(['status'=>'error','message'=>'All password fields are required.'], 422);
}
if ($newPassword !== $confirmPassword) {
    json_response(['status'=>'error','message'=>'New password and confirmation do not match.'], 422);
}
if (strlen($newPassword) < 12 || !preg_match('/[A-Z]/', $newPassword) || !preg_match('/[a-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword) || !preg_match('/[^A-Za-z0-9]/', $newPassword)) {
    json_response(['status'=>'error','message'=>'Password must be at least 12 characters and include upper, lower, number, and symbol.'], 422);
}
if (hash_equals($currentPassword, $newPassword)) {
    json_response(['status'=>'error','message'=>'New password must be different from the current password.'], 422);
}

$stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE id=? AND deleted_at IS NULL AND status="active" LIMIT 1');
$stmt->execute([(int)$user['id']]);
$dbUser = $stmt->fetch();
if (!$dbUser || !password_verify($currentPassword, $dbUser['password_hash'])) {
    log_activity($pdo, (int)$user['id'], 'password_change_failed', 'Invalid current password');
    json_response(['status'=>'error','message'=>'Current password is incorrect.'], 401);
}

$hash = password_hash($newPassword, PASSWORD_DEFAULT);
$pdo->prepare('UPDATE users SET password_hash=?, password_changed_at=NOW(), force_password_change=0, failed_login_count=0 WHERE id=?')->execute([$hash, (int)$user['id']]);
$_SESSION['user']['force_password_change'] = false;
log_activity($pdo, (int)$user['id'], 'password_changed', 'User changed forced/initial password');
json_response(['status'=>'success','message'=>'Password changed successfully.','redirect'=>'dashboard.php']);
