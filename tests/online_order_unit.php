<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/helpers/online_orders.php';

function order_test(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
}
function order_rejects(callable $operation, string $message): void {
    try { $operation(); }
    catch (InvalidArgumentException $e) { return; }
    throw new RuntimeException('FAIL: expected rejection: ' . $message);
}

$payload = [
    'requestId' => '12345678-1234-1234-1234-123456789abc',
    'locationId' => 'NELUKKULAM',
    'customerName' => 'Test Customer',
    'customerPhone' => '+94771234567',
    'customerNote' => 'Please call on arrival',
    'items' => [
        ['productId' => 'website-cup', 'quantity' => 2],
        ['productId' => 'website-cone', 'quantity' => 1],
        ['productId' => 'website-cup', 'quantity' => 1],
    ],
];
$intent = online_order_normalize_intent($payload);
order_test(count($intent['items']) === 2, 'duplicate cart rows are aggregated');
order_test($intent['items'][0]['productId'] === 'website-cone', 'cart rows are deterministically sorted');
order_test($intent['items'][1]['quantity'] === 3, 'aggregated quantity is correct');
order_test(strlen($intent['fingerprint']) === 64, 'canonical intent fingerprint is SHA-256');

order_rejects(static function () use ($payload): void {
    $bad = $payload; $bad['total'] = 100;
    online_order_normalize_intent($bad);
}, 'client cannot submit a total');
order_rejects(static function () use ($payload): void {
    $bad = $payload; $bad['customerName'] = ['attacker'];
    online_order_normalize_intent($bad);
}, 'customer name must be text');
order_rejects(static function () use ($payload): void {
    $bad = $payload; $bad['customerPhone'] = 'abc';
    online_order_normalize_intent($bad);
}, 'invalid customer phone');
order_rejects(static function () use ($payload): void {
    $bad = $payload; $bad['locationId'] = ['wrong-type'];
    online_order_normalize_intent($bad);
}, 'location ID must be text');
order_rejects(static function () use ($payload): void {
    $bad = $payload; $bad['items'][0]['productId'] = ['wrong-type'];
    online_order_normalize_intent($bad);
}, 'product ID must be text');

order_rejects(static function () use ($payload): void {
    $bad = $payload; $bad['items'][0]['quantity'] = 0;
    online_order_normalize_intent($bad);
}, 'zero quantity');
foreach ([true, false, '2', 1.0, 1.5, null] as $invalidQuantity) {
    order_rejects(static function () use ($payload, $invalidQuantity): void {
        $bad = $payload; $bad['items'][0]['quantity'] = $invalidQuantity;
        online_order_normalize_intent($bad);
    }, 'quantity must be a JSON integer');
}
order_rejects(static function () use ($payload): void {
    $bad = $payload; $bad['items'][0]['quantity'] = 101;
    online_order_normalize_intent($bad);
}, 'quantity cannot exceed the per-product limit');

order_rejects(static function () use ($payload): void {
    $bad = $payload; $bad['items'][0]['price'] = 1;
    online_order_normalize_intent($bad);
}, 'client cannot submit a line price');

$bindings = [
    'website' => [
        ['productId' => 'website-cup', 'sku' => 'CUP-001'],
        ['productId' => 'website-cone', 'sku' => 'CONE-001'],
    ],
    'android' => [
        ['productId' => 'android-cup', 'sku' => 'CUP-001'],
    ],
];
$mapping = [
    ['sku'=>'CUP-001','locationId'=>'NELUKKULAM','stockId'=>11,'sourceType'=>'branch','sourceId'=>2],
    ['sku'=>'CONE-001','locationId'=>'NELUKKULAM','stockId'=>12,'sourceType'=>'branch','sourceId'=>2],
    ['sku'=>'CUP-001','locationId'=>'FACTORY','stockId'=>11,'sourceType'=>'factory','sourceId'=>0],
];
$resolved = online_order_resolve_items('website', $intent, $mapping, $bindings);
order_test($resolved['branch_id'] === 2, 'products resolve to explicit branch');
order_test(count($resolved['items']) === 2, 'products resolve to exact ERP stock rows');
order_test($resolved['items'][0]['stock_id'] === 11, 'resolved products are sorted by ERP stock ID');

order_rejects(static function () use ($bindings): void {
    $bad = $bindings; $bad['website'][] = ['productId'=>'website-cup','sku'=>'CUP-001'];
    online_order_validate_bindings($bad);
}, 'duplicate client product ID');
order_rejects(static function () use ($bindings): void {
    $bad = $bindings; $bad['website'][0]['price'] = 100;
    online_order_validate_bindings($bad);
}, 'unexpected binding fields');
order_rejects(static function () use ($bindings): void {
    $bad = $bindings; $bad['website'][0]['productId'] = ['wrong-type'];
    online_order_validate_bindings($bad);
}, 'binding product ID must be text');

order_rejects(static function () use ($intent, $mapping, $bindings): void {
    $badMapping = array_slice($mapping, 0, 2);
    $badMapping[0]['sourceType'] = 'factory';
    $badMapping[0]['sourceId'] = 0;
    online_order_resolve_items('website', $intent, $badMapping, $bindings);
}, 'factory is not enabled for customer collection');

echo "Online order input and explicit mapping tests passed\n";
