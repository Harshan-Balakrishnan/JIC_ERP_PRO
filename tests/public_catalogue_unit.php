<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/helpers/public_catalogue.php';

function catalogue_test(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
}
function catalogue_rejects(callable $operation, string $message): void {
    try {
        $operation();
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException('FAIL: expected rejection: ' . $message);
}

$projection = [
    'items' => [
        ['sku'=>'TEST-CUP','locationId'=>'TEST-SHOP','name'=>'Test Cup','currency'=>'LKR','priceMinor'=>12500,'active'=>true,'availability'=>'in-stock'],
        ['sku'=>'TEST-CONE','locationId'=>'TEST-SHOP','name'=>'Test Cone','currency'=>'LKR','priceMinor'=>10000,'active'=>true,'availability'=>'low-stock'],
    ],
];
$valid = [
    'website' => [
        ['productId'=>'web-cup','sku'=>'TEST-CUP','locationId'=>'TEST-SHOP'],
    ],
    'android' => [
        ['productId'=>'android-cone','sku'=>'TEST-CONE','locationId'=>'TEST-SHOP'],
    ],
];

catalogue_test(validate_publication_bindings($valid, $projection) === $valid, 'valid explicit channel bindings');

catalogue_rejects(static function () use ($projection): void {
    validate_publication_bindings([
        'website'=>[
            ['productId'=>'same-id','sku'=>'TEST-CUP','locationId'=>'TEST-SHOP'],
            ['productId'=>'same-id','sku'=>'TEST-CONE','locationId'=>'TEST-SHOP'],
        ],
        'android'=>[],
    ], $projection);
}, 'duplicate product ID');

catalogue_rejects(static function () use ($projection): void {
    validate_publication_bindings([
        'website'=>[
            ['productId'=>'web-one','sku'=>'TEST-CUP','locationId'=>'TEST-SHOP'],
            ['productId'=>'web-two','sku'=>'TEST-CUP','locationId'=>'TEST-SHOP'],
        ],
        'android'=>[],
    ], $projection);
}, 'duplicate SKU/location binding');

catalogue_rejects(static function () use ($projection): void {
    validate_publication_bindings([
        'website'=>[['productId'=>'web-missing','sku'=>'TEST-UNKNOWN','locationId'=>'TEST-SHOP']],
        'android'=>[],
    ], $projection);
}, 'unmapped SKU/location');

catalogue_rejects(static function () use ($projection): void {
    validate_publication_bindings([
        'website'=>[['productId'=>'web-cup','sku'=>'TEST-CUP','locationId'=>'TEST-SHOP','price'=>1]],
        'android'=>[],
    ], $projection);
}, 'extra client-controlled binding field');

catalogue_rejects(static function () use ($projection): void {
    validate_publication_bindings([
        'website'=>[],
        'android'=>[],
        'shared'=>[],
    ], $projection);
}, 'unexpected channel');

echo "Public catalogue binding validation tests passed\n";
