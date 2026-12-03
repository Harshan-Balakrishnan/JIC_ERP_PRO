<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

function client_ip(): string {
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

function table_exists(PDO $pdo, string $tableName): bool {
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $stmt->execute([$tableName]);
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        error_log('Table existence check failed: ' . $e->getMessage());
        return false;
    }
}

function rate_limit_login(PDO $pdo, string $username): void {
    if (!table_exists($pdo, 'login_attempts')) {
        // Migration not applied yet; allow login rather than breaking emergency access.
        return;
    }
    $max = env_int('LOGIN_MAX_ATTEMPTS', 5);
    $decay = env_int('LOGIN_DECAY_MINUTES', 15);
    $ip = client_ip();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE username=? AND ip_address=? AND success=0 AND attempted_at >= (NOW() - INTERVAL ? MINUTE)');
    $stmt->execute([$username, $ip, $decay]);
    if ((int)$stmt->fetchColumn() >= $max) {
        http_response_code(429);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Too many login attempts. Try again later.']);
        exit;
    }
}

function record_login_attempt(PDO $pdo, string $username, bool $success, ?int $userId = null): void {
    try {
        if (!table_exists($pdo, 'login_attempts')) {
            return;
        }
        $stmt = $pdo->prepare('INSERT INTO login_attempts (username, user_id, ip_address, user_agent, success) VALUES (?,?,?,?,?)');
        $stmt->execute([$username, $userId, client_ip(), substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255), $success ? 1 : 0]);
    } catch (Throwable $e) {
        error_log('Login attempt audit failed: ' . $e->getMessage());
    }
}

function clean_filename_ext(string $mime): ?string {
    return ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
}

function secure_product_image_upload(string $fieldName = 'image'): ?string {
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Image upload error.');
    if ($_FILES[$fieldName]['size'] > env_int('UPLOAD_MAX_BYTES', 2 * 1024 * 1024)) throw new RuntimeException('Image must be less than 2MB.');

    $tmp = $_FILES[$fieldName]['tmp_name'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';
    $ext = clean_filename_ext($mime);
    if (!$ext) throw new RuntimeException('Only JPG, PNG, and WEBP images are allowed.');
    if (@getimagesize($tmp) === false) throw new RuntimeException('Invalid image file.');

    $uploadDir = dirname(__DIR__, 2) . '/storage/uploads/products/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true)) throw new RuntimeException('Upload storage unavailable.');
    $fileName = bin2hex(random_bytes(24)) . '.' . $ext;
    $target = $uploadDir . $fileName;
    if (!move_uploaded_file($tmp, $target)) throw new RuntimeException('Failed to save image.');
    chmod($target, 0640);
    return 'storage/uploads/products/' . $fileName;
}
