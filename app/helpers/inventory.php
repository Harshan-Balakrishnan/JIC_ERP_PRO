<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

function inventory_reserved_quantity(PDO $pdo, int $stockId, string $type, int $locationId = 0, ?string $businessDate = null, ?int $excludeOrderId = null): int {
    if ($stockId <= 0 || !in_array($type, ['factory','branch','van'], true)) throw new InvalidArgumentException('Invalid inventory reservation lookup.');
    $locationSql = $type === 'factory' ? 'oi.stock_location_id IS NULL' : 'oi.stock_location_id=?';
    $params = [$stockId, $type];
    if ($type !== 'factory') $params[] = $locationId;
    $dateSql = '';
    if ($type === 'van') {
        $dateSql = ' AND oi.stock_business_date=?';
        $params[] = $businessDate ?: date('Y-m-d');
    }
    $excludeSql = '';
    if ($excludeOrderId !== null) {
        $excludeSql = ' AND o.id<>?';
        $params[] = $excludeOrderId;
    }
    $sql = "SELECT COALESCE(SUM(oi.quantity),0)
            FROM online_order_items oi
            JOIN online_orders o ON o.id=oi.order_id
            WHERE oi.stock_id=? AND oi.stock_location_type=? AND {$locationSql}{$dateSql}
              AND ((o.status='pending_payment' AND o.expires_at>UTC_TIMESTAMP())
                   OR o.status IN ('payment_review','paid','preparing','ready')){$excludeSql}";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;

        // Legacy ERP installations may have neither online-order table while the
        // public order API is disabled. A partial migration or an enabled API must
        // never silently turn reserved stock into sellable stock.
        $check = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                              WHERE TABLE_SCHEMA=DATABASE()
                                AND TABLE_NAME IN ('online_orders','online_order_items')");
        $presentTables = (int)$check->fetchColumn();
        if (env_bool('JIC_PUBLIC_ORDER_API_ENABLED', false) || $presentTables > 0) {
            throw new RuntimeException('Online reservation schema is missing or incomplete; stock operation blocked.', 0, $e);
        }
        return 0;
    }
}

function inventory_assert_available_after_change(PDO $pdo, string $type, int $locationId, int $stockId, int $newQuantity, ?string $businessDate = null, ?int $excludeOrderId = null): void {
    if ($newQuantity < 0) throw new RuntimeException('Stock cannot become negative.');
    $reserved = inventory_reserved_quantity($pdo, $stockId, $type, $locationId, $businessDate, $excludeOrderId);
    if ($newQuantity < $reserved) {
        throw new RuntimeException('This change would reduce physical stock below ' . $reserved . ' units reserved for online orders.');
    }
}

function inventory_supports_location_columns(PDO $pdo): bool {
    static $cache = null;
    if ($cache !== null) return $cache;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="stock_movements" AND COLUMN_NAME="location_type"');
    $stmt->execute();
    return $cache = ((int)$stmt->fetchColumn() > 0);
}

function insert_stock_movement(PDO $pdo, array $data): void {
    // Accept both old and canonical field names so older callers do not silently lose traceability.
    $data['source_location_type'] = $data['source_location_type'] ?? ($data['source_type'] ?? null);
    $data['source_location_id'] = $data['source_location_id'] ?? ($data['source_id'] ?? null);
    $data['destination_location_type'] = $data['destination_location_type'] ?? ($data['destination_type'] ?? null);
    $data['destination_location_id'] = $data['destination_location_id'] ?? ($data['destination_id'] ?? null);

    if (inventory_supports_location_columns($pdo)) {
        $stmt = $pdo->prepare('INSERT INTO stock_movements (stock_id, branch_id, location_type, location_id, source_location_type, source_location_id, destination_location_type, destination_location_id, movement_type, qty_change, balance_after, reference_type, reference_id, note, movement_status, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $data['stock_id'], $data['branch_id'] ?? null, $data['location_type'] ?? null, $data['location_id'] ?? null,
            $data['source_location_type'], $data['source_location_id'], $data['destination_location_type'], $data['destination_location_id'],
            $data['movement_type'], $data['qty_change'], $data['balance_after'], $data['reference_type'] ?? null, $data['reference_id'] ?? null,
            $data['note'] ?? null, $data['movement_status'] ?? 'posted', $data['created_by'] ?? null
        ]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO stock_movements (stock_id, branch_id, movement_type, qty_change, balance_after, reference_type, reference_id, note, created_by) VALUES (?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$data['stock_id'], $data['branch_id'] ?? null, $data['movement_type'], $data['qty_change'], $data['balance_after'], $data['reference_type'] ?? null, $data['reference_id'] ?? null, $data['note'] ?? null, $data['created_by'] ?? null]);
    }
}

function inventory_location_table(string $type): array {
    if ($type === 'branch') return ['branch_inventory', 'branch_id'];
    if ($type === 'van') return ['van_inventory', 'van_id'];
    throw new InvalidArgumentException('Unsupported non-factory inventory location.');
}

function validate_inventory_location(PDO $pdo, string $type, int $locationId): void {
    if ($type === 'factory') return;
    if ($locationId <= 0) throw new RuntimeException('Location id is required.');
    if ($type === 'branch') {
        $stmt = $pdo->prepare('SELECT id FROM branches WHERE id=? AND deleted_at IS NULL LIMIT 1');
    } elseif ($type === 'van') {
        $stmt = $pdo->prepare('SELECT id FROM vans WHERE id=? AND deleted_at IS NULL LIMIT 1');
    } else {
        throw new RuntimeException('Invalid inventory location type.');
    }
    $stmt->execute([$locationId]);
    if (!$stmt->fetchColumn()) throw new RuntimeException('Inventory location not found.');
}

function lock_location_stock(PDO $pdo, string $type, int $locationId, int $stockId, ?string $businessDate = null): int {
    validate_inventory_location($pdo, $type, $locationId);
    if ($type === 'factory') {
        $stmt = $pdo->prepare('SELECT current_stock FROM stock WHERE id=? AND deleted_at IS NULL FOR UPDATE');
        $stmt->execute([$stockId]);
        $row = $stmt->fetch();
        if (!$row) throw new RuntimeException('Product not found.');
        return (int)$row['current_stock'];
    }
    [$table, $idCol] = inventory_location_table($type);
    if ($type === 'van') {
        $businessDate = $businessDate ?: date('Y-m-d');
        $pdo->prepare("INSERT INTO {$table} ({$idCol}, stock_id, quantity, business_date) VALUES (?,?,0,?) ON DUPLICATE KEY UPDATE quantity=quantity")
            ->execute([$locationId, $stockId, $businessDate]);
        $stmt = $pdo->prepare("SELECT quantity,deleted_at FROM {$table} WHERE {$idCol}=? AND stock_id=? AND business_date=? FOR UPDATE");
        $stmt->execute([$locationId, $stockId, $businessDate]);
        $row = $stmt->fetch();
        if (!$row || $row['deleted_at'] !== null) throw new RuntimeException('Van inventory balance is not active.');
        return (int)$row['quantity'];
    } else {
        $pdo->prepare("INSERT INTO {$table} ({$idCol}, stock_id, quantity) VALUES (?,?,0) ON DUPLICATE KEY UPDATE quantity=quantity")
            ->execute([$locationId, $stockId]);
        $stmt = $pdo->prepare("SELECT quantity,deleted_at FROM {$table} WHERE {$idCol}=? AND stock_id=? FOR UPDATE");
        $stmt->execute([$locationId, $stockId]);
        $row = $stmt->fetch();
        if (!$row || $row['deleted_at'] !== null) throw new RuntimeException('Branch inventory balance is not active.');
        return (int)$row['quantity'];
    }
    return (int)$stmt->fetchColumn();
}

function add_location_stock(PDO $pdo, string $type, int $locationId, int $stockId, int $delta, ?string $businessDate = null): int {
    validate_inventory_location($pdo, $type, $locationId);
    if ($delta < 0) {
        $current = lock_location_stock($pdo, $type, $locationId, $stockId, $businessDate);
        inventory_assert_available_after_change($pdo, $type, $locationId, $stockId, $current + $delta, $businessDate);
    }
    if ($type === 'factory') {
        $stmt = $pdo->prepare('UPDATE stock SET current_stock=current_stock+?, updated_at=NOW() WHERE id=? AND current_stock + ? >= 0');
        $stmt->execute([$delta, $stockId, $delta]);
        if ($stmt->rowCount() === 0) {
            $exists = $pdo->prepare('SELECT COUNT(*) FROM stock WHERE id=? AND deleted_at IS NULL');
            $exists->execute([$stockId]);
            if ((int)$exists->fetchColumn() === 0) throw new RuntimeException('Product not found.');
            if ($delta < 0) throw new RuntimeException('Insufficient factory stock.');
        }
        $stmt = $pdo->prepare('SELECT current_stock FROM stock WHERE id=?');
        $stmt->execute([$stockId]);
        $balance = (int)$stmt->fetchColumn();
        if ($balance < 0) throw new RuntimeException('Factory stock cannot become negative.');
        return $balance;
    }
    [$table, $idCol] = inventory_location_table($type);
    if ($type === 'van') {
        $businessDate = $businessDate ?: date('Y-m-d');
        $pdo->prepare("INSERT INTO {$table} ({$idCol}, stock_id, quantity, business_date) VALUES (?,?,0,?) ON DUPLICATE KEY UPDATE quantity=quantity")
            ->execute([$locationId, $stockId, $businessDate]);
        $upd = $pdo->prepare("UPDATE {$table} SET quantity=quantity+? WHERE {$idCol}=? AND stock_id=? AND business_date=? AND deleted_at IS NULL AND quantity + ? >= 0");
        $upd->execute([$delta, $locationId, $stockId, $businessDate, $delta]);
        $changed = $upd->rowCount();
        $stmt = $pdo->prepare("SELECT quantity FROM {$table} WHERE {$idCol}=? AND stock_id=? AND business_date=? AND deleted_at IS NULL");
        $stmt->execute([$locationId, $stockId, $businessDate]);
        $current = $stmt->fetchColumn();
        if ($current === false) throw new RuntimeException('Van inventory balance is not active.');
        if ($changed === 0 && $delta < 0 && (int)$current < -$delta) throw new RuntimeException('Insufficient van stock.');
        return (int)$current;
    } else {
        $pdo->prepare("INSERT INTO {$table} ({$idCol}, stock_id, quantity) VALUES (?,?,0) ON DUPLICATE KEY UPDATE quantity=quantity")
            ->execute([$locationId, $stockId]);
        $upd = $pdo->prepare("UPDATE {$table} SET quantity=quantity+? WHERE {$idCol}=? AND stock_id=? AND deleted_at IS NULL AND quantity + ? >= 0");
        $upd->execute([$delta, $locationId, $stockId, $delta]);
        $changed = $upd->rowCount();
        $stmt = $pdo->prepare("SELECT quantity FROM {$table} WHERE {$idCol}=? AND stock_id=? AND deleted_at IS NULL");
        $stmt->execute([$locationId, $stockId]);
        $current = $stmt->fetchColumn();
        if ($current === false) throw new RuntimeException('Branch inventory balance is not active.');
        if ($changed === 0 && $delta < 0 && (int)$current < -$delta) throw new RuntimeException('Insufficient branch stock.');
        return (int)$current;
    }
    $balance = (int)$stmt->fetchColumn();
    if ($balance < 0) throw new RuntimeException(ucfirst($type) . ' stock cannot become negative.');
    return $balance;
}

function set_location_stock(PDO $pdo, string $type, int $locationId, int $stockId, int $qty, ?string $businessDate = null): void {
    if ($qty < 0) throw new RuntimeException('Counted quantity cannot be negative.');
    validate_inventory_location($pdo, $type, $locationId);
    // Lock the physical balance before reading reservations. This makes the
    // availability check and absolute stock count one serialized operation.
    lock_location_stock($pdo, $type, $locationId, $stockId, $businessDate);
    inventory_assert_available_after_change($pdo, $type, $locationId, $stockId, $qty, $businessDate);
    if ($type === 'factory') {
        $pdo->prepare('UPDATE stock SET current_stock=?, updated_at=NOW() WHERE id=?')->execute([$qty, $stockId]);
        return;
    }
    [$table, $idCol] = inventory_location_table($type);
    if ($type === 'van') {
        $businessDate = $businessDate ?: date('Y-m-d');
        $stmt = $pdo->prepare("UPDATE {$table} SET quantity=? WHERE {$idCol}=? AND stock_id=? AND business_date=? AND deleted_at IS NULL");
        $stmt->execute([$qty, $locationId, $stockId, $businessDate]);
        $check = $pdo->prepare("SELECT quantity FROM {$table} WHERE {$idCol}=? AND stock_id=? AND business_date=? AND deleted_at IS NULL");
        $check->execute([$locationId, $stockId, $businessDate]);
    } else {
        $stmt = $pdo->prepare("UPDATE {$table} SET quantity=? WHERE {$idCol}=? AND stock_id=? AND deleted_at IS NULL");
        $stmt->execute([$qty, $locationId, $stockId]);
        $check = $pdo->prepare("SELECT quantity FROM {$table} WHERE {$idCol}=? AND stock_id=? AND deleted_at IS NULL");
        $check->execute([$locationId, $stockId]);
    }
    if ($check->fetchColumn() === false) throw new RuntimeException('Inventory balance is not active.');
}

function branch_inventory_quantity_or_null(PDO $pdo, int $branchId, int $stockId): ?int {
    if ($branchId <= 0) return null;
    $stmt = $pdo->prepare('SELECT quantity FROM branch_inventory WHERE branch_id=? AND stock_id=? AND deleted_at IS NULL FOR UPDATE');
    $stmt->execute([$branchId, $stockId]);
    $v = $stmt->fetchColumn();
    return $v === false ? null : (int)$v;
}

function branch_location_type(PDO $pdo, ?int $branchId): string {
    if (!$branchId || $branchId <= 0) return 'factory';
    $stmt = $pdo->prepare('SELECT COALESCE(branch_type, type) FROM branches WHERE id=? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$branchId]);
    $type = (string)($stmt->fetchColumn() ?: 'branch');
    return $type === 'factory' ? 'factory' : 'branch';
}
