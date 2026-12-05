<?php
declare(strict_types=1);
if (getenv('JIC_SYNTHETIC_CI_DB') !== '1') {
    fwrite(STDERR, "Restricted to the isolated synthetic CI database.\n"); exit(2);
}
$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=jic_phase2_ci;charset=utf8mb4', 'root', 'jic_ci_only', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function owner_http_check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$message);
}
// This disposable database is created exclusively by CI. No existing tables are dropped.
$pdo->exec('CREATE TABLE roles (id INT PRIMARY KEY, name VARCHAR(80) NOT NULL) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE users (id INT PRIMARY KEY, role_id INT NOT NULL, status VARCHAR(20) NOT NULL, deleted_at DATETIME NULL) ENGINE=InnoDB');
$pdo->exec("INSERT INTO roles VALUES (1,'Owner'),(2,'Manager')");
$pdo->exec("INSERT INTO users VALUES (1,1,'active',NULL),(2,2,'active',NULL),(3,1,'blocked',NULL)");
$sql = file_get_contents(__DIR__.'/../database/migrations/010_festival_theme_settings.sql');
$sql = preg_replace('/^--.*$/m', '', $sql);
foreach (explode(';', $sql) as $statement) if (trim($statement) !== '') $pdo->exec($statement);
$fixture = tempnam(sys_get_temp_dir(), 'jic_festival_review_');
if ($fixture === false) throw new RuntimeException('Unable to create test fixture');
$fixtureSource = <<<'FIXTURE'
<?php
declare(strict_types=1);
if (getenv('JIC_SYNTHETIC_CI_DB') !== '1') exit(2);
$args = json_decode(base64_decode($argv[1], true), true, 512, JSON_THROW_ON_ERROR);
putenv('DB_HOST=127.0.0.1'); putenv('DB_PORT=3306'); putenv('DB_NAME=jic_phase2_ci');
putenv('DB_USER=root'); putenv('DB_PASS=jic_ci_only'); putenv('APP_DEBUG=false');
putenv('JIC_FESTIVAL_ADMIN_ENABLED='.($args['enabled'] ? 'true' : 'false'));
$_SERVER['REQUEST_METHOD'] = $args['method']; $_SERVER['REQUEST_URI'] = '/festival_settings.php';
$_POST = $args['post'];
http_response_code(200);
register_shutdown_function(static function(): void { fwrite(STDERR, "\nCODE:".http_response_code()); });
require_once getenv('JIC_TEST_REPO_ROOT').'/app/helpers/session.php';
session_id(bin2hex(random_bytes(16)));
start_secure_session();
if ($args['id'] > 0) $_SESSION['user'] = ['id'=>$args['id'], 'role_name'=>'Owner'];
$_SESSION['csrf_token'] = 'synthetic-csrf';
require getenv('JIC_TEST_REPO_ROOT').'/public/festival_settings.php';
FIXTURE;
file_put_contents($fixture, $fixtureSource);
putenv('JIC_TEST_REPO_ROOT='.dirname(__DIR__));
function run_owner_page(string $fixture, bool $enabled, int $id, string $method, array $post = []): array {
    $arg = base64_encode(json_encode(compact('enabled', 'id', 'method', 'post'), JSON_THROW_ON_ERROR));
    $proc = proc_open([PHP_BINARY, $fixture, $arg], [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Failed to start page fixture');
    $body = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($proc);
    if ($exit !== 0 || !preg_match('/CODE:([0-9]+)/', $errors, $m)) throw new RuntimeException('Page fixture failed: '.$errors);
    return [(int)$m[1], $body];
}
try {
    [$code] = run_owner_page($fixture, false, 1, 'GET');
    owner_http_check($code === 404, 'feature disabled');
    [$code] = run_owner_page($fixture, true, 0, 'GET');
    owner_http_check($code === 302, 'login required');
    foreach ([2,3] as $id) {
        [$code] = run_owner_page($fixture, true, $id, 'GET');
        owner_http_check($code === 403, 'manager and blocked owner denied despite session role');
    }
    [$code,$body] = run_owner_page($fixture, true, 1, 'GET');
    owner_http_check($code === 200 && str_contains($body, 'Festival themes'), 'active owner can view');
    $form = ['csrf_token'=>'invalid','revision'=>'0','action'=>'save','festivalMode'=>'scheduled',
        'festivalAutoFixed'=>'','festivalTheme'=>'pongal','festivalStartDate'=>'2027-01-14','festivalEndDate'=>'2027-01-15'];
    [$code] = run_owner_page($fixture, true, 1, 'POST', $form);
    owner_http_check($code === 419, 'invalid CSRF rejected');
    owner_http_check((int)$pdo->query('SELECT COUNT(*) FROM festival_theme_settings')->fetchColumn() === 0, 'CSRF rejection leaves settings untouched');
    $form['csrf_token'] = 'synthetic-csrf'; $form['action'] = 'preview';
    [$code,$body] = run_owner_page($fixture, true, 1, 'POST', $form);
    owner_http_check($code === 200 && str_contains($body, 'PREVIEW ONLY'), 'owner can preview');
    owner_http_check((int)$pdo->query('SELECT COUNT(*) FROM festival_theme_settings')->fetchColumn() === 0, 'preview does not save');
    $form['action'] = 'save';
    [$code,$body] = run_owner_page($fixture, true, 1, 'POST', $form);
    owner_http_check($code === 200 && str_contains($body, 'settings saved'), 'owner can save');
    owner_http_check((int)$pdo->query('SELECT revision FROM festival_theme_settings WHERE id=1')->fetchColumn() === 1, 'revision saved');
    [$code,$body] = run_owner_page($fixture, true, 1, 'POST', $form);
    owner_http_check($code === 200 && str_contains($body, 'Someone else changed'), 'stale edit reported');
    owner_http_check((int)$pdo->query('SELECT COUNT(*) FROM festival_theme_history')->fetchColumn() === 1, 'stale edit creates no history');
    $form['revision'] = '1'; $form['festivalStartDate'] = '2027-02-29';
    [$code,$body] = run_owner_page($fixture, true, 1, 'POST', $form);
    owner_http_check(str_contains($body, 'Choose valid dates'), 'invalid date rejected');
    owner_http_check((int)$pdo->query('SELECT revision FROM festival_theme_settings WHERE id=1')->fetchColumn() === 1, 'invalid save leaves revision unchanged');
    echo "Festival owner screen access, CSRF, preview and save tests passed\n";
} finally {
    unlink($fixture);
}
