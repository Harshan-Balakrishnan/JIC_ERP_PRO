<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/helpers/pos_idempotency.php';
function check(bool $value, string $msg): void { if (!$value) throw new RuntimeException($msg); }
function rejects(array $p): void {
    try { pos_normalize_intent($p); } catch (InvalidArgumentException $e) { return; }
    throw new RuntimeException('Invalid request was accepted');
}
$base = ['request_id'=>'12345678-1234-1234-1234-123456789abc','items'=>[['stock_id'=>3,'qty'=>2],['stock_id'=>1,'qty'=>1],['stock_id'=>3,'qty'=>1]],'discount_amount'=>1.25,'paid_amount'=>20,'payment_method'=>'cash'];
$a = pos_normalize_intent($base);
check($a['intent']['items'] === [['stock_id'=>1,'qty'=>1],['stock_id'=>3,'qty'=>3]], 'Cannot aggregate and order lines');
$b = $base; $b['items'] = array_reverse($base['items']);
check(pos_normalize_intent($b)['fingerprint'] === $a['fingerprint'], 'Reordered request must match');
$b['paid_amount'] = 21;
check(pos_normalize_intent($b)['fingerprint'] !== $a['fingerprint'], 'Changed intent must differ');
check(pos_minor_amount(1.255) === 126, 'Minor amount rounding');
rejects(array_replace($base,['request_id'=>'invalid']));
rejects(array_replace($base,['paid_amount'=>-1]));
rejects(array_replace($base,['items'=>[['stock_id'=>1,'qty'=>0]]]));
rejects(array_replace($base,['payment_method'=>'unknown']));
echo "POS request normalization tests passed\n";
