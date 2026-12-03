<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
$project = dirname(__DIR__);
$xampp = rtrim($argv[1] ?? 'C:\\xampp', "\\/");
$dumpExe = $xampp . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'mysqldump.exe';
if (!is_file($dumpExe)) {
    fwrite(STDERR, "mysqldump.exe not found: $dumpExe\n");
    exit(1);
}

function envFile(string $path): array {
    $result = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $result[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
    }
    return $result;
}

$envPath = $project . DIRECTORY_SEPARATOR . '.env';
if (!is_file($envPath)) { fwrite(STDERR, ".env not found.\n"); exit(1); }
$env = envFile($envPath);
foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $key) {
    if (!array_key_exists($key, $env)) { fwrite(STDERR, "$key missing from .env\n"); exit(1); }
}

$profile = getenv('USERPROFILE') ?: $project;
$backup = $profile . DIRECTORY_SEPARATOR . 'Documents' . DIRECTORY_SEPARATOR . 'JANUSHAN_ERP_PRO_Backups' . DIRECTORY_SEPARATOR . date('Ymd_His');
if (!mkdir($backup, 0775, true) && !is_dir($backup)) { fwrite(STDERR, "Cannot create backup folder.\n"); exit(1); }

$escape = static fn(string $v): string => '"' . str_replace(['\\','"'], ['\\\\','\\"'], $v) . '"';
$cnf = tempnam(sys_get_temp_dir(), 'janushan_backup_') . '.cnf';
file_put_contents($cnf, "[client]\r\nhost=".$escape($env['DB_HOST'])."\r\nport=".(int)$env['DB_PORT']."\r\nuser=".$escape($env['DB_USER'])."\r\npassword=".$escape($env['DB_PASS'])."\r\nprotocol=tcp\r\n");
$dbFile = $backup . DIRECTORY_SEPARATOR . $env['DB_NAME'] . '.sql';
$cmd = escapeshellarg($dumpExe) . ' --defaults-extra-file=' . escapeshellarg($cnf) . ' --single-transaction --routines --triggers --events --result-file=' . escapeshellarg($dbFile) . ' ' . escapeshellarg($env['DB_NAME']);
passthru($cmd, $code);
@unlink($cnf);
if ($code !== 0 || !is_file($dbFile) || filesize($dbFile) === 0) { fwrite(STDERR, "Database backup failed.\n"); exit(1); }

$zipFile = $backup . DIRECTORY_SEPARATOR . 'janushan_erp_source.zip';
$ps = '$ErrorActionPreference="Stop"; Compress-Archive -Path ' . escapeshellarg($project . DIRECTORY_SEPARATOR . '*') . ' -DestinationPath ' . escapeshellarg($zipFile) . ' -Force';
$psCmd = 'powershell.exe -NoProfile -ExecutionPolicy Bypass -Command ' . escapeshellarg($ps);
passthru($psCmd, $zipCode);
if ($zipCode !== 0) {
    fwrite(STDERR, "Source ZIP backup failed, but database backup was created at: $dbFile\n");
    exit(1);
}

echo "Backup completed successfully.\n$backup\n";
