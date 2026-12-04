<?php
declare(strict_types=1);

require_once __DIR__ . '/catalogue_export.php';

function public_catalogue_exact_keys(array $value, array $keys): bool {
    $actual = array_keys($value);
    sort($actual, SORT_STRING);
    sort($keys, SORT_STRING);
    return $actual === $keys;
}

/** Validate explicit owner-maintained product-ID to ERP SKU/location bindings. */
function validate_publication_bindings(mixed $value, array $projection): array {
    if (!is_array($value) || !public_catalogue_exact_keys($value, ['website', 'android'])) {
        throw new InvalidArgumentException('Bindings must contain website and android lists only.');
    }

    $rows = [];
    foreach (($projection['items'] ?? []) as $row) {
        if (!is_array($row) || !isset($row['sku'], $row['locationId'])) {
            throw new InvalidArgumentException('Invalid catalogue projection.');
        }
        $rows[json_encode([$row['sku'], $row['locationId']], JSON_THROW_ON_ERROR)] = true;
    }

    foreach (['website', 'android'] as $channel) {
        $bindings = $value[$channel];
        if (!is_array($bindings) || !array_is_list($bindings) || count($bindings) > 500) {
            throw new InvalidArgumentException('Each channel must contain up to 500 explicit bindings.');
        }

        $ids = [];
        $pairs = [];
        foreach ($bindings as $binding) {
            if (!is_array($binding) || !public_catalogue_exact_keys($binding, ['productId', 'sku', 'locationId'])) {
                throw new InvalidArgumentException('Invalid product binding.');
            }

            $productId = $binding['productId'];
            $sku = $binding['sku'];
            $locationId = $binding['locationId'];
            if (!is_string($productId) || !is_string($sku) || !is_string($locationId) ||
                !valid_catalogue_text($productId, 128) ||
                preg_match('/[\/\x00-\x1F]/', $productId) ||
                !valid_catalogue_text($sku, 80) ||
                !valid_catalogue_text($locationId, 80)) {
                throw new InvalidArgumentException('Invalid product, SKU or location identifier.');
            }

            $pair = json_encode([$sku, $locationId], JSON_THROW_ON_ERROR);
            if (isset($ids[$productId]) || isset($pairs[$pair]) || !isset($rows[$pair])) {
                throw new InvalidArgumentException('Duplicate or unmapped product binding.');
            }
            $ids[$productId] = true;
            $pairs[$pair] = true;
        }
    }

    return $value;
}

/** Read a small private JSON file that must live outside the public web root. */
function read_private_catalogue_json(string $path): array {
    if (trim($path) === '') {
        throw new RuntimeException('Private catalogue configuration is not configured.');
    }
    $real = realpath($path);
    $publicRoot = realpath(dirname(__DIR__, 2) . '/public');
    if ($real === false || !is_file($real) || !is_readable($real) ||
        ($publicRoot !== false && ($real === $publicRoot || str_starts_with($real, $publicRoot . DIRECTORY_SEPARATOR)))) {
        throw new RuntimeException('Private catalogue configuration is unavailable.');
    }
    $size = filesize($real);
    if ($size === false || $size > 4 * 1024 * 1024) {
        throw new RuntimeException('Private catalogue configuration exceeds the size limit.');
    }
    $decoded = json_decode((string)file_get_contents($real), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
        throw new RuntimeException('Private catalogue configuration must be a JSON object or list.');
    }
    return $decoded;
}

function build_public_catalogue_publication(PDO $pdo, string $date, array $mapping, array $bindings): array {
    $projection = export_catalogue($pdo, validate_catalogue_mapping($mapping), $date);
    if (count($projection['items']) > 500) {
        throw new RuntimeException('Public catalogue exceeds the item limit.');
    }
    $publication = [
        'mode' => 'erp-preview',
        'projection' => $projection,
        'bindings' => validate_publication_bindings($bindings, $projection),
    ];
    $encoded = json_encode($publication, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (strlen($encoded) > 500000) {
        throw new RuntimeException('Public catalogue exceeds the response size limit.');
    }
    return $publication;
}
