<?php
declare(strict_types=1);

final class PosRequestConflict extends RuntimeException {}

function pos_minor_amount(mixed $value): int {
    // Convert decimal intent before rounding. Multiplying binary floats first can
    // round a half-cent below its intended decimal boundary.
    if (is_int($value)) $raw = (string)$value;
    elseif (is_float($value) && is_finite($value)) $raw = json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    elseif (is_string($value)) $raw = trim($value);
    else throw new InvalidArgumentException('Invalid monetary amount.');
    if (!preg_match('/^(\d+)(?:\.(\d+))?$/D', $raw, $parts)) throw new InvalidArgumentException('Invalid monetary amount.');
    $wholeText = ltrim($parts[1], '0');
    if (strlen($wholeText) > 10) throw new InvalidArgumentException('Invalid monetary amount.');
    $whole = (int)$wholeText;
    if ($whole > 1000000000) throw new InvalidArgumentException('Invalid monetary amount.');
    $fraction = str_pad($parts[2] ?? '', 3, '0');
    $minor = $whole * 100 + (int)substr($fraction, 0, 2) + ((int)$fraction[2] >= 5 ? 1 : 0);
    if ($minor > 100000000000) throw new InvalidArgumentException('Invalid monetary amount.');
    return $minor;
}

/** Normalize intent before opening the sale transaction; price and cost remain server-owned. */
function pos_normalize_intent(array $payload): array {
    $requestKey = is_string($payload['request_id'] ?? null) ? trim($payload['request_id']) : '';
    if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $requestKey)) {
        throw new InvalidArgumentException('A valid sale request ID is required.');
    }
    $rawItems = $payload['items'] ?? [];
    if (!is_array($rawItems) || count($rawItems) === 0 || count($rawItems) > 500) throw new InvalidArgumentException('Select valid sale items.');
    $quantities = [];
    foreach ($rawItems as $item) {
        if (!is_array($item)) throw new InvalidArgumentException('Invalid sale item.');
        $id = filter_var($item['stock_id'] ?? null, FILTER_VALIDATE_INT);
        $qty = filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0 || $qty === false || $qty <= 0 || $qty > 1000000) throw new InvalidArgumentException('Invalid product quantity.');
        $quantities[$id] = ($quantities[$id] ?? 0) + $qty;
        if ($quantities[$id] > 1000000) throw new InvalidArgumentException('Product quantity exceeds limit.');
    }
    ksort($quantities, SORT_NUMERIC);
    $items = [];
    foreach ($quantities as $id => $qty) $items[] = ['stock_id'=>(int)$id,'qty'=>$qty];
    $method = $payload['payment_method'] ?? 'cash';
    if (!in_array($method, ['cash','card','online','credit','mixed'], true)) throw new InvalidArgumentException('Unsupported payment method.');
    $customer = filter_var($payload['customer_id'] ?? 0, FILTER_VALIDATE_INT);
    if ($customer === false || $customer < 0) throw new InvalidArgumentException('Invalid customer.');
    $intent = ['items'=>$items, 'discount_minor'=>pos_minor_amount($payload['discount_amount'] ?? 0),
        'tendered_minor'=>pos_minor_amount($payload['paid_amount'] ?? 0), 'customer_id'=>(int)$customer, 'payment_method'=>$method];
    return ['request_id'=>strtolower($requestKey), 'fingerprint'=>hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR)), 'intent'=>$intent];
}

/** Claim or read the unique request in the SAME InnoDB transaction as the sale. */
function pos_request_claim(PDO $pdo, int $cashierId, string $key, string $fingerprint): ?array {
    $pdo->prepare('INSERT INTO pos_sale_requests (cashier_id, request_key, request_hash) VALUES (?,?,?) ON DUPLICATE KEY UPDATE request_key=request_key')
        ->execute([$cashierId, $key, $fingerprint]);
    $st = $pdo->prepare('SELECT request_hash, result_json FROM pos_sale_requests WHERE cashier_id=? AND request_key=? FOR UPDATE');
    $st->execute([$cashierId, $key]);
    $row = $st->fetch();
    if (!$row) throw new LogicException('Request claim was not persisted');
    if (!hash_equals((string)$row['request_hash'], $fingerprint)) throw new PosRequestConflict('This request ID belongs to a different sale. Review the original transaction.');
    if ($row['result_json'] === null) return null;
    $result = json_decode($row['result_json'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($result) || ($result['status'] ?? '') !== 'success') throw new LogicException('Stored sale response is invalid');
    return $result;
}

function pos_request_complete(PDO $pdo, int $cashierId, string $key, int $saleId, array $result): void {
    $st = $pdo->prepare('UPDATE pos_sale_requests SET sale_id=?, result_json=?, completed_at=NOW() WHERE cashier_id=? AND request_key=? AND result_json IS NULL');
    $st->execute([$saleId, json_encode($result, JSON_THROW_ON_ERROR), $cashierId, $key]);
    if ($st->rowCount() !== 1) throw new LogicException('Could not persist sale result');
}
