<?php
declare(strict_types=1);
/**
 * Static production hardening tests.
 * Run without a database: php tests/static_security_tests.php
 */
$root = realpath(__DIR__ . '/..');
$failures = [];
function fail_static(array &$failures, string $message): void { $failures[] = $message; }
function file_text(string $path): string { return file_exists($path) ? (string)file_get_contents($path) : ''; }

$apiFiles = glob($root . '/api/*/*.php') ?: [];
foreach ($apiFiles as $file) {
    $rel = substr($file, strlen($root) + 1);
    $txt = file_text($file);
    if (str_contains($rel, 'api/auth/login.php') || str_contains($rel, 'api/auth/logout.php')) continue;
    if ($rel === 'api/public/festival.php') {
        foreach (['JIC_PUBLIC_FESTIVAL_ENABLED', 'JIC_PUBLIC_FESTIVAL_EDGE_RATE_LIMIT_CONFIRMED', 'JIC_PUBLIC_FESTIVAL_ALLOWED_ORIGINS', 'festival_public_snapshot'] as $needle) {
            if (!str_contains($txt, $needle)) fail_static($failures, "Public festival endpoint missing {$needle}");
        }
        continue;
    }
    if ($rel === 'api/public/catalogue.php') {
        foreach (['JIC_PUBLIC_CATALOGUE_ENABLED', 'JIC_PUBLIC_CATALOGUE_EDGE_RATE_LIMIT_CONFIRMED', 'read_private_catalogue_json'] as $needle) {
            if (!str_contains($txt, $needle)) fail_static($failures, "Public catalogue endpoint missing {$needle}");
        }
        continue;
    }
    if (in_array($rel, ['api/public/orders/create.php', 'api/public/orders/status.php'], true)) {
        foreach (['apply_public_api_cors', 'require_public_order_api_enabled', 'require_public_order_channel', 'require_public_order_identity'] as $needle) {
            if (!str_contains($txt, $needle)) fail_static($failures, "Public order endpoint missing {$needle}: {$rel}");
        }
        continue;
    }
    if (!preg_match('/require_(permission|any_permission|login)\s*\(/', $txt)) fail_static($failures, "API endpoint lacks auth enforcement: {$rel}");
}
if (!file_exists($root . '/api/insert_stock.php')) fail_static($failures, 'Missing protected product-stock endpoint.');
else {
    $txt = file_text($root . '/api/insert_stock.php');
    foreach (['require_permission', "require_method('POST')", 'verify_csrf', 'secure_product_image_upload', 'log_activity'] as $needle) {
        if (!str_contains($txt, $needle)) fail_static($failures, "api/insert_stock.php missing {$needle}");
    }
}

$writeFiles = [];
foreach (array_merge(glob($root . '/api/*.php') ?: [], $apiFiles) as $file) {
    $txt = file_text($file);
    if (preg_match('/\$_POST|request_payload\s*\(|\bINSERT\b|\bUPDATE\b|\bDELETE\b|move_uploaded_file\s*\(/i', $txt)) $writeFiles[] = $file;
}
foreach ($writeFiles as $file) {
    $rel = substr($file, strlen($root) + 1);
    if (str_contains($rel, 'api/auth/logout.php')) continue;
    $txt = file_text($file);
    if (!str_contains($txt, 'verify_csrf')) fail_static($failures, "Write endpoint lacks CSRF enforcement: {$rel}");
    if (!preg_match('/require_method\s*\(\s*[\'\"]POST[\'\"]\s*\)/', $txt)) fail_static($failures, "Write endpoint lacks POST enforcement: {$rel}");
}

if (file_exists($root . '/public/index.html')) fail_static($failures, 'Legacy public/index.html product form still exists.');
foreach (glob($root . '/public/*.php') ?: [] as $file) {
    $rel = substr($file, strlen($root) + 1);
    if (basename($file) === 'login.php') continue;
    $txt = file_text($file);
    if (!preg_match('/require_(permission|login)\s*\(/', $txt)) fail_static($failures, "Public page lacks login/permission enforcement: {$rel}");
}

foreach (array_merge(glob($root . '/database/*.sql') ?: [], glob($root . '/database/migrations/*.sql') ?: [], glob($root . '/database/rollback/*.sql') ?: []) as $file) {
    $rel = substr($file, strlen($root) + 1);
    $txt = strtoupper(file_text($file));
    foreach (['ADD COLUMN IF NOT EXISTS', 'ADD INDEX IF NOT EXISTS', 'ADD KEY IF NOT EXISTS'] as $bad) {
        if (str_contains($txt, $bad)) fail_static($failures, "MySQL/MariaDB portability risk in {$rel}: {$bad}");
    }
    if (str_contains($txt, "'FRANCHISE'")) fail_static($failures, "Out-of-scope franchise value appears in {$rel}");
}

foreach (glob($root . '/public/assets/js/*.js') ?: [] as $file) {
    $rel = substr($file, strlen($root) + 1);
    $txt = file_text($file);
    if (preg_match('/\.html\s*\(\s*`[^`]*\$\{(?!\s*esc\s*\()/s', $txt)) {
        fail_static($failures, "Possible unescaped dynamic HTML in {$rel}");
    }
}

$criticalFiles = [
    'app/helpers/session.php' => ['SESSION_IDLE_TIMEOUT','SESSION_ABSOLUTE_TIMEOUT','session.cookie_httponly','session.use_strict_mode','verify_csrf'],
    'app/middleware/auth.php' => ['security_headers','force_password_change','require_permission','Content-Security-Policy'],
    'app/helpers/security.php' => ['rate_limit_login','record_login_attempt','secure_product_image_upload','getimagesize'],
];
foreach ($criticalFiles as $rel => $needles) {
    $txt = file_text($root . '/' . $rel);
    foreach ($needles as $needle) if (!str_contains($txt, $needle)) fail_static($failures, "{$rel} missing {$needle}");
}

if ($failures) {
    echo "FAIL\n" . implode("\n", $failures) . "\n";
    exit(1);
}
echo "PASS: static security and portability checks completed.\n";
