<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/helpers/festival_settings_store.php';
if (getenv('JIC_SYNTHETIC_CI_DB') !== '1') {
    fwrite(STDERR, "This test is restricted to the isolated synthetic CI database.\n");
    exit(2);
}
$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=jic_phase2_ci;charset=utf8mb4', 'root', 'jic_ci_only', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
function check_festival_store(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $message);
}
// Execute the actual migration as temporary tables on this disposable connection.
$sql = file_get_contents(__DIR__ . '/../database/migrations/010_festival_theme_settings.sql');
$sql = preg_replace('/^--.*$/m', '', $sql);
$sql = str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', $sql);
foreach (explode(';', $sql) as $statement) if (trim($statement) !== '') $pdo->exec($statement);

$initial = festival_settings_read($pdo);
check_festival_store($initial['revision'] === 0 && $initial['settings']['festivalMode'] === 'off', 'default disabled');
$settings = ['festivalMode'=>'scheduled', 'festivalAutoFixed'=>'on', 'festivalTheme'=>'pongal',
    'festivalStartDate'=>'2027-01-14', 'festivalEndDate'=>'2027-01-15'];
$saved = festival_settings_save($pdo, $settings, 0, 7);
check_festival_store($saved['revision'] === 1 && festival_settings_read($pdo) === $saved, 'first save and read');
$changed = $settings;
$changed['festivalTheme'] = 'deepavali';
$saved = festival_settings_save($pdo, $changed, 1, 8);
check_festival_store($saved['revision'] === 2 && festival_settings_read($pdo) === $saved, 'revision advances');
$history = $pdo->query('SELECT revision, changed_by FROM festival_theme_history ORDER BY revision')->fetchAll();
check_festival_store(count($history) === 2 && (int)$history[0]['changed_by'] === 7 && (int)$history[1]['changed_by'] === 8, 'both changes recorded');
try {
    festival_settings_save($pdo, $settings, 1, 9);
    throw new RuntimeException('FAIL: stale edit accepted');
} catch (FestivalRevisionConflict $e) {}
check_festival_store(festival_settings_read($pdo) === $saved, 'stale edit preserves latest settings');
try {
    festival_settings_save($pdo, array_merge($settings, ['festivalStartDate'=>'2027-02-29']), 2, 9);
    throw new RuntimeException('FAIL: invalid date accepted');
} catch (InvalidArgumentException $e) {}
check_festival_store(festival_settings_read($pdo) === $saved, 'invalid edit preserves settings');
$pdo->exec('DROP TEMPORARY TABLE festival_theme_history');
try {
    festival_settings_save($pdo, $settings, 2, 9);
    throw new RuntimeException('FAIL: change without history accepted');
} catch (PDOException $e) {}
check_festival_store(festival_settings_read($pdo) === $saved, 'history failure rolls back settings');
echo "Festival storage revision, validation and atomic history tests passed\n";
