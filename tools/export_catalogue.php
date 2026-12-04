<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../app/helpers/catalogue_export.php';
$args = getopt('', ['mapping:', 'date:', 'staging']);
if (!isset($args['mapping'],$args['date']) || !array_key_exists('staging',$args)) {
    fwrite(STDERR,"Usage: php tools/export_catalogue.php --mapping=approved-local-mapping.json --date=YYYY-MM-DD --staging\n");
    exit(2);
}
try {
    if (!is_string($args['mapping']) || !is_file($args['mapping']) || filesize($args['mapping']) > 4*1024*1024) throw new RuntimeException('Mapping file unavailable or too large.');
    $mapping=json_decode(file_get_contents($args['mapping']),true,512,JSON_THROW_ON_ERROR);
    validate_catalogue_mapping($mapping);
    $date=catalogue_business_date((string)$args['date']);
    // Use only the owner's approved staging configuration; no production publish or credentials in output.
    require_once __DIR__ . '/../app/config/db.php';
    $pdo->exec('SET TRANSACTION READ ONLY');
    $pdo->beginTransaction();
    $projection=export_catalogue($pdo,$mapping,$date);
    $pdo->commit();
    echo json_encode($projection,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $e) {
    if(isset($pdo)&&$pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR,"Catalogue export stopped; check the staging mapping and database configuration.\n");
    exit(1);
}
