<?php
declare(strict_types=1);
$fixture = tempnam(sys_get_temp_dir(), 'jic_festival_feed_');
if ($fixture === false) throw new RuntimeException('Cannot create fixture');
$src = <<<'FIXTURE'
<?php
declare(strict_types=1);
$a = json_decode(base64_decode($argv[1], true), true, 512, JSON_THROW_ON_ERROR);
putenv('JIC_PUBLIC_FESTIVAL_ENABLED='.$a['enabled']);
putenv('JIC_PUBLIC_FESTIVAL_EDGE_RATE_LIMIT_CONFIRMED='.$a['edge']);
putenv('JIC_PUBLIC_FESTIVAL_ALLOWED_ORIGINS=https://review.example');
$_SERVER['REQUEST_METHOD'] = $a['method'];
$_SERVER['HTTP_ORIGIN'] = $a['origin'];
http_response_code(200);
register_shutdown_function(static function(): void { fwrite(STDERR, "\nCODE:".http_response_code()); });
require getenv('JIC_TEST_REPO_ROOT').'/api/public/festival.php';
FIXTURE;
file_put_contents($fixture, $src);
putenv('JIC_TEST_REPO_ROOT='.dirname(__DIR__));
function feed_case(string $fixture, string $enabled, string $edge, string $method, string $origin): int {
    $arg = base64_encode(json_encode(compact('enabled','edge','method','origin'), JSON_THROW_ON_ERROR));
    $proc = proc_open([PHP_BINARY, $fixture, $arg], [1=>['pipe','w'],2=>['pipe','w']], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Cannot start feed fixture');
    stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($proc);
    if ($exit !== 0 || !preg_match('/CODE:([0-9]+)/', $errors, $m)) throw new RuntimeException('Feed fixture failed: '.$errors);
    return (int)$m[1];
}
try {
    foreach ([
        ['false','false','GET','',503],
        ['true','false','GET','',503],
        ['false','true','GET','',503],
        ['true','true','GET','https://untrusted.example',403],
        ['true','true','POST','https://review.example',405],
        ['false','false','OPTIONS','https://review.example',204],
    ] as [$enabled,$edge,$method,$origin,$expected]) {
        if (feed_case($fixture,$enabled,$edge,$method,$origin) !== $expected) throw new RuntimeException('Unexpected feed gate response');
    }
    echo "Festival publication disabled, origin and method checks passed\n";
} finally { unlink($fixture); }
