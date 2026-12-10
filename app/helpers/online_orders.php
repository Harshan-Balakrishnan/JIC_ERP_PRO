<?php
declare(strict_types=1);

require_once __DIR__ . '/pos_idempotency.php';
require_once __DIR__ . '/catalogue_export.php';
require_once __DIR__ . '/public_catalogue.php';
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/accounting.php';
require_once __DIR__ . '/audit.php';

/** Validate owner-maintained client product-ID to ERP SKU bindings. */
function online_order_validate_bindings(mixed $value): array {
    if (!is_array($value) || !public_catalogue_exact_keys($value, ['website', 'android'])) {
        throw new InvalidArgumentException('Order bindings must contain website and android lists only.');
    }
    foreach (['website', 'android'] as $channel) {
        $entries = $value[$channel];
        if (!is_array($entries) || !array_is_list($entries) || count($entries) > 500) {
            throw new InvalidArgumentException('Order bindings must be lists of up to 500 products.');
        }
        $seen = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || !public_catalogue_exact_keys($entry, ['productId', 'sku']) ||
                !is_string($entry['productId'] ?? null) || !is_string($entry['sku'] ?? null) ||
                !valid_catalogue_text($entry['productId'], 128) ||
                !valid_catalogue_text($entry['sku'], 80)) {
                throw new InvalidArgumentException('Invalid order product binding.');
            }
            if (isset($seen[$entry['productId']])) {
                throw new InvalidArgumentException('Duplicate client product ID in order bindings.');
            }
            $seen[$entry['productId']] = true;
        }
    }
    return $value;
}

/** Normalize untrusted customer intent; monetary values and stock are never accepted from clients. */
function online_order_normalize_intent(array $payload): array {
    $allowed = ['requestId', 'locationId', 'items', 'customerName', 'customerPhone', 'customerNote'];
    if (array_diff(array_keys($payload), $allowed)) {
        throw new InvalidArgumentException('Order request contains unsupported fields.');
    }
    $requestId = is_string($payload['requestId'] ?? null) ? strtolower(trim($payload['requestId'])) : '';
    if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $requestId)) {
        throw new InvalidArgumentException('A valid order request ID is required.');
    }
    $locationId = $payload['locationId'] ?? null;
    if (!is_string($locationId) || !valid_catalogue_text($locationId, 80)) {
        throw new InvalidArgumentException('Select a valid collection location.');
    }

    if (!is_string($payload['customerName'] ?? null) || !is_string($payload['customerPhone'] ?? null) ||
        (isset($payload['customerNote']) && !is_string($payload['customerNote']))) {
        throw new InvalidArgumentException('Customer details must be text.');
    }
    $name = trim($payload['customerName']);
    if (!valid_catalogue_text($name, 150)) throw new InvalidArgumentException('Enter your name.');
    $phone = preg_replace('/[\s().-]+/', '', trim($payload['customerPhone'])) ?? '';
    if (!preg_match('/^\+?[0-9]{8,15}$/D', $phone)) throw new InvalidArgumentException('Enter a valid contact phone number.');
    $note = trim($payload['customerNote'] ?? '');
    if (preg_match('//u', $note) !== 1 || preg_match_all('/./us', $note) > 255) {
        throw new InvalidArgumentException('Order note is too long or invalid.');
    }

    $rawItems = $payload['items'] ?? null;
    if (!is_array($rawItems) || !array_is_list($rawItems) || count($rawItems) < 1 || count($rawItems) > 30) {
        throw new InvalidArgumentException('Select between 1 and 30 products.');
    }
    $quantities = [];
    foreach ($rawItems as $item) {
        if (!is_array($item) || array_diff(array_keys($item), ['productId', 'quantity'])) {
            throw new InvalidArgumentException('Invalid order item.');
        }
        $productId = $item['productId'] ?? null;
        $quantity = $item['quantity'] ?? null;
        // Require an actual JSON integer. FILTER_VALIDATE_INT also accepts values
        // such as true and numeric strings, which can silently change an order.
        if (!is_string($productId) || !valid_catalogue_text($productId, 128) || !is_int($quantity) || $quantity < 1 || $quantity > 100) {
            throw new InvalidArgumentException('Invalid product or quantity.');
        }
        $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
        if ($quantities[$productId] > 100) throw new InvalidArgumentException('Product quantity exceeds the permitted limit.');
    }
    ksort($quantities, SORT_STRING);
    $items = [];
    foreach ($quantities as $productId => $quantity) $items[] = ['productId' => $productId, 'quantity' => $quantity];

    $fingerprintPayload = [
        'locationId' => $locationId,
        'items' => $items,
        'customerName' => $name,
        'customerPhone' => $phone,
        'customerNote' => $note,
    ];
    return [
        'request_id' => $requestId,
        'location_id' => $locationId,
        'customer_name' => $name,
        'customer_phone' => $phone,
        'customer_note' => $note,
        'items' => $items,
        'fingerprint' => hash('sha256', json_encode($fingerprintPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
    ];
}

/** Resolve every requested client product to one explicit ERP SKU and physical branch. */
function online_order_resolve_items(string $channel, array $intent, array $mapping, array $bindings): array {
    if (!in_array($channel, ['website', 'android'], true)) throw new InvalidArgumentException('Unsupported order channel.');
    $mapping = validate_catalogue_mapping($mapping);
    $bindings = online_order_validate_bindings($bindings);

    $bindingIndex = [];
    foreach ($bindings[$channel] as $binding) $bindingIndex[$binding['productId']] = $binding['sku'];
    $mappingIndex = [];
    foreach ($mapping as $entry) {
        if ($entry['locationId'] === $intent['location_id']) $mappingIndex[$entry['sku']] = $entry;
    }

    $resolved = [];
    $branchId = null;
    foreach ($intent['items'] as $item) {
        $sku = $bindingIndex[$item['productId']] ?? null;
        if (!is_string($sku) || !isset($mappingIndex[$sku])) {
            throw new InvalidArgumentException('One or more products are not available at the selected location.');
        }
        $entry = $mappingIndex[$sku];
        // Customer collection initially supports retail branches only. Factory, van and warehouse
        // workflows require their own fulfilment, opening-hour and daily-stock policies.
        if ($entry['sourceType'] !== 'branch' || $entry['sourceId'] <= 0) {
            throw new InvalidArgumentException('Online collection is not enabled for this inventory location.');
        }
        if ($branchId !== null && $branchId !== $entry['sourceId']) {
            throw new InvalidArgumentException('All products in one order must use the same collection branch.');
        }
        $branchId = $entry['sourceId'];
        $key = (string)$entry['stockId'];
        if (!isset($resolved[$key])) {
            $resolved[$key] = [
                'stock_id' => $entry['stockId'],
                'sku' => $entry['sku'],
                'public_location_id' => $entry['locationId'],
                'stock_location_type' => 'branch',
                'stock_location_id' => $entry['sourceId'],
                'quantity' => 0,
                'product_ids' => [],
            ];
        }
        $resolved[$key]['quantity'] += $item['quantity'];
        $resolved[$key]['product_ids'][] = $item['productId'];
        if ($resolved[$key]['quantity'] > 100) throw new InvalidArgumentException('Combined product quantity exceeds the permitted limit.');
    }
    if ($branchId === null || !$resolved) throw new InvalidArgumentException('The order does not contain any mapped products.');
    usort($resolved, static fn(array $a, array $b): int => $a['stock_id'] <=> $b['stock_id']);
    return ['branch_id' => $branchId, 'items' => array_values($resolved)];
}

function online_order_event(PDO $pdo, int $orderId, string $eventType, ?int $actorUserId = null, array $data = []): void {
    $json = $data ? json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null;
    $pdo->prepare('INSERT INTO online_order_events (order_id,event_type,actor_user_id,event_data) VALUES (?,?,?,?)')
        ->execute([$orderId, $eventType, $actorUserId, $json]);
}

function online_order_snapshot(array $row, bool $includeFinancials = true): array {
    $result = [
        'orderId' => (int)$row['id'],
        'orderNumber' => (string)$row['order_no'],
        'status' => (string)$row['status'],
        'fulfilmentType' => (string)$row['fulfilment_type'],
        'createdAt' => (string)$row['created_at'],
        'expiresAt' => (new DateTimeImmutable((string)$row['expires_at'], new DateTimeZone('UTC')))->format('Y-m-d\\TH:i:s\\Z'),
    ];
    if ($includeFinancials) {
        $result['currency'] = (string)$row['currency'];
        $result['subtotalMinor'] = (int)$row['subtotal_minor'];
        $result['totalMinor'] = (int)$row['total_minor'];
    }
    return $result;
}

/** Create a 15-minute (configurable) stock hold using the same physical inventory rows as POS. */
function online_order_create(PDO $pdo, array $identity, string $channel, array $intent, array $resolved, int $holdMinutes): array {
    if ($holdMinutes < 5 || $holdMinutes > 60) throw new RuntimeException('Online order hold duration is not safely configured.');
    $project = (string)($identity['project_id'] ?? '');
    $uid = (string)($identity['uid'] ?? '');
    if ($project === '' || $uid === '' || strlen($project) > 64 || strlen($uid) > 128) {
        throw new RuntimeException('Customer identity is invalid.');
    }

    $pdo->beginTransaction();
    try {
        $claim = $pdo->prepare('INSERT INTO online_order_requests (channel,firebase_project_id,firebase_uid,request_id,request_hash) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE request_id=request_id');
        $claim->execute([$channel, $project, $uid, $intent['request_id'], $intent['fingerprint']]);
        $claimRead = $pdo->prepare('SELECT request_hash,order_id FROM online_order_requests WHERE channel=? AND firebase_project_id=? AND firebase_uid=? AND request_id=? FOR UPDATE');
        $claimRead->execute([$channel, $project, $uid, $intent['request_id']]);
        $prior = $claimRead->fetch();
        if (!$prior || !hash_equals((string)$prior['request_hash'], $intent['fingerprint'])) {
            throw new RuntimeException('This request ID has already been used for a different order.');
        }
        if ($prior['order_id'] !== null) {
            $existing = $pdo->prepare('SELECT * FROM online_orders WHERE id=? AND firebase_project_id=? AND firebase_uid=?');
            $existing->execute([(int)$prior['order_id'], $project, $uid]);
            $row = $existing->fetch();
            if (!$row) throw new RuntimeException('The original order request requires owner reconciliation.');
            $pdo->commit();
            return online_order_snapshot($row) + ['duplicate' => true];
        }

        $branch = $pdo->prepare("SELECT id FROM branches WHERE id=? AND type='retail_shop' AND status='active' AND deleted_at IS NULL FOR UPDATE");
        $branch->execute([(int)$resolved['branch_id']]);
        if (!$branch->fetchColumn()) throw new RuntimeException('The selected collection branch is unavailable.');

        $subtotalMinor = 0;
        $validated = [];
        foreach ($resolved['items'] as $item) {
            $stockStmt = $pdo->prepare('SELECT id,product_name,price,cost_price,status FROM stock WHERE id=? AND deleted_at IS NULL FOR UPDATE');
            $stockStmt->execute([(int)$item['stock_id']]);
            $stock = $stockStmt->fetch();
            if (!$stock || $stock['status'] !== 'active') throw new RuntimeException('A selected product is no longer available.');

            $inventoryStmt = $pdo->prepare('SELECT quantity FROM branch_inventory WHERE branch_id=? AND stock_id=? AND deleted_at IS NULL FOR UPDATE');
            $inventoryStmt->execute([(int)$item['stock_location_id'], (int)$item['stock_id']]);
            $inventory = $inventoryStmt->fetch();
            if (!$inventory) throw new RuntimeException('Stock balance is not configured at the selected branch.');

            $onHand = (int)$inventory['quantity'];
            $held = inventory_reserved_quantity($pdo, (int)$item['stock_id'], 'branch', (int)$item['stock_location_id']);
            $quantity = (int)$item['quantity'];
            if ($onHand - $held < $quantity) throw new RuntimeException($stock['product_name'] . ' does not have enough available stock at this branch.');

            $unitPrice = pos_minor_amount($stock['price']);
            $unitCost = pos_minor_amount($stock['cost_price'] ?? 0);
            if ($unitPrice <= 0 || $unitPrice > intdiv(9007199254740991, $quantity) ||
                $subtotalMinor > 9007199254740991 - ($unitPrice * $quantity)) {
                throw new RuntimeException('A product price is invalid or the order total is too large.');
            }
            $lineMinor = $unitPrice * $quantity;
            $subtotalMinor += $lineMinor;
            $validated[] = $item + [
                'product_name' => (string)$stock['product_name'],
                'unit_price_minor' => $unitPrice,
                'unit_cost_minor' => $unitCost,
                'line_total_minor' => $lineMinor,
            ];
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Colombo'));
        $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+' . $holdMinutes . ' minutes')->format('Y-m-d H:i:s');
        $orderNo = 'JIC-ON-' . $now->format('ymdHis') . '-' . random_int(1000, 9999);
        $insert = $pdo->prepare("INSERT INTO online_orders (order_no,channel,firebase_project_id,firebase_uid,branch_id,fulfilment_type,customer_name,customer_phone,customer_note,currency,subtotal_minor,total_minor,status,expires_at) VALUES (?,?,?,?,?,'pickup',?,?,?,'LKR',?,?, 'pending_payment',?)");
        $insert->execute([
            $orderNo, $channel, $project, $uid, (int)$resolved['branch_id'],
            $intent['customer_name'], $intent['customer_phone'], $intent['customer_note'],
            $subtotalMinor, $subtotalMinor, $expiresAt,
        ]);
        $orderId = (int)$pdo->lastInsertId();

        $lineInsert = $pdo->prepare('INSERT INTO online_order_items (order_id,stock_id,sku,product_name,public_location_id,stock_location_type,stock_location_id,quantity,unit_price_minor,unit_cost_minor,line_total_minor) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($validated as $item) {
            $lineInsert->execute([
                $orderId, (int)$item['stock_id'], $item['sku'], $item['product_name'], $item['public_location_id'],
                'branch', (int)$item['stock_location_id'], (int)$item['quantity'],
                $item['unit_price_minor'], $item['unit_cost_minor'], $item['line_total_minor'],
            ]);
        }
        $requestUpdate = $pdo->prepare('UPDATE online_order_requests SET order_id=? WHERE channel=? AND firebase_project_id=? AND firebase_uid=? AND request_id=? AND order_id IS NULL');
        $requestUpdate->execute([$orderId, $channel, $project, $uid, $intent['request_id']]);
        if ($requestUpdate->rowCount() !== 1) throw new LogicException('Order idempotency record could not be completed.');
        online_order_event($pdo, $orderId, 'order_created', null, ['channel' => $channel, 'locationId' => $intent['location_id']]);
        $rowStmt = $pdo->prepare('SELECT * FROM online_orders WHERE id=?');
        $rowStmt->execute([$orderId]);
        $row = $rowStmt->fetch();
        if (!$row) throw new LogicException('Created order could not be reloaded.');
        $pdo->commit();
        return online_order_snapshot($row) + ['duplicate' => false];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Customer can see only orders tied to the verified Firebase project and UID. */
function online_order_customer_status(PDO $pdo, array $identity, string $orderNo): array {
    $stmt = $pdo->prepare('SELECT * FROM online_orders WHERE order_no=? AND firebase_project_id=? AND firebase_uid=? LIMIT 1');
    $stmt->execute([$orderNo, $identity['project_id'], $identity['uid']]);
    $order = $stmt->fetch();
    if (!$order) throw new RuntimeException('Order not found.');
    $itemsStmt = $pdo->prepare('SELECT product_name,quantity,unit_price_minor,line_total_minor FROM online_order_items WHERE order_id=? ORDER BY id');
    $itemsStmt->execute([(int)$order['id']]);
    $items = array_map(static fn(array $item): array => [
        'productName' => $item['product_name'],
        'quantity' => (int)$item['quantity'],
        'unitPriceMinor' => (int)$item['unit_price_minor'],
        'lineTotalMinor' => (int)$item['line_total_minor'],
    ], $itemsStmt->fetchAll());
    return online_order_snapshot($order) + ['items' => $items];
}

/** Record payment only after staff independently verifies the credit in the bank account. */
function online_order_verify_bank_payment(PDO $pdo, int $orderId, string $reference, int $amountMinor, int $staffId): array {
    $reference = strtoupper(preg_replace('/[\s-]+/', '', trim($reference)) ?? '');
    if (!preg_match('/^[A-Z0-9\/]{6,80}$/D', $reference) || $amountMinor <= 0) {
        throw new InvalidArgumentException('Enter a valid bank reference and exact credited amount.');
    }
    $referenceHash = hash('sha256', $reference);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM online_orders WHERE id=? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) throw new RuntimeException('Order not found.');
        if ($order['status'] === 'paid') {
            // A staff double-click or a lost HTTP response must not turn a
            // successful bank verification into a misleading second failure.
            $existingStmt = $pdo->prepare("SELECT reference_hash,amount_minor FROM online_order_payments WHERE order_id=? AND status='verified' LIMIT 1");
            $existingStmt->execute([$orderId]);
            $existing = $existingStmt->fetch();
            if ($existing &&
                hash_equals((string)$existing['reference_hash'], $referenceHash) &&
                (int)$existing['amount_minor'] === $amountMinor) {
                $pdo->commit();
                return ['orderId'=>$orderId,'status'=>'paid','amountMinor'=>$amountMinor,'currency'=>'LKR','duplicate'=>true];
            }
            throw new RuntimeException('This order has already been paid; different payment details require owner reconciliation.');
        }
        if ($order['status'] !== 'pending_payment') throw new RuntimeException('This order is not awaiting payment verification.');
        $expiry = new DateTimeImmutable((string)$order['expires_at'], new DateTimeZone('UTC'));
        if ($expiry->getTimestamp() <= time()) throw new RuntimeException('The stock hold has expired. Do not confirm this payment; send it for owner reconciliation.');
        if ($amountMinor !== (int)$order['total_minor']) throw new RuntimeException('Bank credit must match the exact order total.');
        try {
            $payment = $pdo->prepare("INSERT INTO online_order_payments (order_id,payment_method,bank_reference,reference_hash,amount_minor,currency,status,verified_by,verified_at) VALUES (?,'bank_transfer',?,?,?,'LKR','verified',?,NOW())");
            $payment->execute([$orderId, $reference, $referenceHash, $amountMinor, $staffId]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') throw new RuntimeException('This bank reference has already been recorded.');
            throw $e;
        }
        $pdo->prepare("UPDATE online_orders SET status='paid',payment_verified_by=?,payment_verified_at=NOW() WHERE id=? AND status='pending_payment'")
            ->execute([$staffId, $orderId]);
        online_order_event($pdo, $orderId, 'bank_payment_verified', $staffId, [
            'amountMinor' => $amountMinor,
            'referenceLast4' => substr($reference, -4),
        ]);
        $pdo->commit();
        return ['orderId' => $orderId, 'status' => 'paid', 'amountMinor' => $amountMinor, 'currency' => 'LKR'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Fulfil a paid order once, posting the ERP sale, stock movement and journal atomically. */
function online_order_fulfil(PDO $pdo, int $orderId, int $staffId): array {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM online_orders WHERE id=? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) throw new RuntimeException('Order not found.');
        if ($order['status'] === 'fulfilled' && !empty($order['sale_id'])) {
            $pdo->commit();
            return ['orderId' => $orderId, 'saleId' => (int)$order['sale_id'], 'duplicate' => true];
        }
        if ($order['status'] !== 'paid') throw new RuntimeException('Only a bank-verified paid order can be fulfilled.');
        $paymentCheck = $pdo->prepare("SELECT id FROM online_order_payments WHERE order_id=? AND status='verified' FOR UPDATE");
        $paymentCheck->execute([$orderId]);
        if (!$paymentCheck->fetchColumn()) throw new RuntimeException('Verified bank payment record is missing.');

        $itemsStmt = $pdo->prepare('SELECT * FROM online_order_items WHERE order_id=? ORDER BY stock_id,stock_location_type,stock_location_id');
        $itemsStmt->execute([$orderId]);
        $items = $itemsStmt->fetchAll();
        if (!$items) throw new RuntimeException('Order has no items.');

        $branchId = (int)$order['branch_id'];
        $branchStmt = $pdo->prepare("SELECT id FROM branches WHERE id=? AND type='retail_shop' AND status='active' AND deleted_at IS NULL FOR UPDATE");
        $branchStmt->execute([$branchId]);
        if (!$branchStmt->fetchColumn()) throw new RuntimeException('Collection branch is no longer active.');

        $cogsMinor = 0;
        $subtotalCheck = 0;
        foreach ($items as $item) {
            if (($item['stock_location_type'] ?? '') !== 'branch' ||
                (int)($item['stock_location_id'] ?? 0) !== $branchId ||
                (int)$item['quantity'] <= 0 ||
                (int)$item['unit_price_minor'] * (int)$item['quantity'] !== (int)$item['line_total_minor']) {
                throw new RuntimeException('Order line integrity check failed; owner reconciliation is required.');
            }
            $stockStmt = $pdo->prepare('SELECT id,product_name,status FROM stock WHERE id=? AND deleted_at IS NULL FOR UPDATE');
            $stockStmt->execute([(int)$item['stock_id']]);
            $stock = $stockStmt->fetch();
            if (!$stock || $stock['status'] !== 'active') throw new RuntimeException('An ordered stock item is no longer active; owner reconciliation is required.');
            $inventoryStmt = $pdo->prepare('SELECT quantity FROM branch_inventory WHERE branch_id=? AND stock_id=? AND deleted_at IS NULL FOR UPDATE');
            $inventoryStmt->execute([$branchId, (int)$item['stock_id']]);
            $inventory = $inventoryStmt->fetch();
            if (!$inventory) throw new RuntimeException('The original stock location balance is missing.');
            $onHand = (int)$inventory['quantity'];
            $held = inventory_reserved_quantity($pdo, (int)$item['stock_id'], 'branch', $branchId);
            if ($onHand < $held) throw new RuntimeException('Reserved inventory is below physical stock; owner reconciliation is required.');
            $subtotalCheck += (int)$item['line_total_minor'];
            $cogsMinor += (int)$item['unit_cost_minor'] * (int)$item['quantity'];
        }
        if ($subtotalCheck !== (int)$order['subtotal_minor'] ||
            (int)$order['total_minor'] !== (int)$order['subtotal_minor']) {
            throw new RuntimeException('Order financial snapshot does not balance; owner reconciliation is required.');
        }

        if (!accounting_table_exists($pdo, 'journal_entries')) {
            throw new RuntimeException('Accounting schema is not installed; order fulfilment is blocked.');
        }
        $invoiceNo = 'JIC-ON-' . date('Ymd-His') . '-' . random_int(1000, 9999);
        $subtotal = ((int)$order['subtotal_minor']) / 100;
        $total = ((int)$order['total_minor']) / 100;
        $cogs = $cogsMinor / 100;
        $saleInsert = $pdo->prepare("INSERT INTO sales (invoice_no,branch_id,customer_id,cashier_id,shift_id,subtotal,discount_amount,total_amount,paid_amount,balance_amount,payment_method,payment_status,sale_status,notes) VALUES (?,?,NULL,?,NULL,?,0,?,?,0,'online','paid','completed',?)");
        $saleInsert->execute([
            $invoiceNo, $branchId, $staffId, $subtotal, $total, $total,
            'Online order ' . $order['order_no'],
        ]);
        $saleId = (int)$pdo->lastInsertId();

        $saleItemInsert = $pdo->prepare('INSERT INTO sale_items (sale_id,stock_id,product_name,qty,unit_price,cost_price,line_total,stock_location_type,stock_location_id) VALUES (?,?,?,?,?,?,?,?,?)');
        foreach ($items as $item) {
            $qty = (int)$item['quantity'];
            $unitPrice = ((int)$item['unit_price_minor']) / 100;
            $unitCost = ((int)$item['unit_cost_minor']) / 100;
            $lineTotal = ((int)$item['line_total_minor']) / 100;
            $saleItemInsert->execute([
                $saleId, (int)$item['stock_id'], $item['product_name'], $qty, $unitPrice, $unitCost,
                $lineTotal, 'branch', $branchId,
            ]);
            $updateInventory = $pdo->prepare('UPDATE branch_inventory SET quantity=quantity-? WHERE branch_id=? AND stock_id=? AND deleted_at IS NULL AND quantity>=?');
            $updateInventory->execute([$qty, $branchId, (int)$item['stock_id'], $qty]);
            if ($updateInventory->rowCount() !== 1) throw new RuntimeException('Stock changed during fulfilment; retry after checking the order.');
            $pdo->prepare('UPDATE stock SET sold_qty=sold_qty+?,updated_at=NOW() WHERE id=?')->execute([$qty, (int)$item['stock_id']]);
            $balanceStmt = $pdo->prepare('SELECT quantity FROM branch_inventory WHERE branch_id=? AND stock_id=?');
            $balanceStmt->execute([$branchId, (int)$item['stock_id']]);
            $balanceAfter = (int)$balanceStmt->fetchColumn();
            insert_stock_movement($pdo, [
                'stock_id' => (int)$item['stock_id'],
                'branch_id' => $branchId,
                'location_type' => 'branch',
                'location_id' => $branchId,
                'movement_type' => 'sale',
                'qty_change' => -$qty,
                'balance_after' => $balanceAfter,
                'reference_type' => 'sale',
                'reference_id' => $saleId,
                'note' => 'Online order ' . $order['order_no'],
                'created_by' => $staffId,
            ]);
        }

        post_sale_accounting($pdo, $saleId, $branchId, $total, $total, $cogs, 'online', $staffId);
        $pdo->prepare("UPDATE online_orders SET status='fulfilled',sale_id=?,fulfilled_at=NOW() WHERE id=? AND status='paid'")
            ->execute([$saleId, $orderId]);
        online_order_event($pdo, $orderId, 'order_fulfilled', $staffId, ['saleId' => $saleId, 'invoiceNo' => $invoiceNo]);
        log_activity($pdo, $staffId, 'online_order_fulfilled', 'Online order ' . $order['order_no'] . ' posted as ' . $invoiceNo, 'online_order', $orderId);
        $pdo->commit();
        return ['orderId' => $orderId, 'saleId' => $saleId, 'invoiceNo' => $invoiceNo, 'duplicate' => false];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Expire only unpaid holds; paid orders are never auto-released. */
function online_order_expire_due(PDO $pdo, int $limit = 100): int {
    $limit = max(1, min(500, $limit));
    $pdo->beginTransaction();
    try {
        $rows = $pdo->query("SELECT id FROM online_orders WHERE status='pending_payment' AND expires_at<=UTC_TIMESTAMP() ORDER BY expires_at,id LIMIT " . $limit . " FOR UPDATE")->fetchAll();
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            $pdo->prepare("UPDATE online_orders SET status='expired' WHERE id=? AND status='pending_payment'")->execute([$id]);
            online_order_event($pdo, $id, 'stock_hold_expired');
        }
        $pdo->commit();
        return count($rows);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
