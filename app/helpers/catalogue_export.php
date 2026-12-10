<?php
declare(strict_types=1);
require_once __DIR__ . '/pos_idempotency.php';
require_once __DIR__ . '/inventory.php';

function valid_catalogue_text(mixed $v, int $max): bool {
    return is_string($v) && trim($v) !== '' && preg_match('//u', $v) === 1 && preg_match_all('/./us', $v) <= $max;
}

/** Explicit owner-approved mapping. No inferred branch or generated SKU. */
function validate_catalogue_mapping(mixed $value): array {
    if (!is_array($value) || !array_is_list($value) || count($value) > 10000) throw new InvalidArgumentException('Mapping must be a list of up to 10000 entries.');
    $seen = [];
    $physical = [];
    foreach ($value as $entry) {
        if (!is_array($entry) || count($entry) !== 5 || !valid_catalogue_text($entry['sku'] ?? null, 80) || !valid_catalogue_text($entry['locationId'] ?? null, 80) ||
            !is_int($entry['stockId'] ?? null) || $entry['stockId'] <= 0 ||
            !in_array($entry['sourceType'] ?? null, ['factory','branch','van'], true) || !is_int($entry['sourceId'] ?? null) ||
            ($entry['sourceType'] === 'factory' ? $entry['sourceId'] !== 0 : $entry['sourceId'] <= 0) ) {
            throw new InvalidArgumentException('Invalid catalogue mapping entry.');
        }
        $publicKey = json_encode([$entry['sku'], $entry['locationId']], JSON_THROW_ON_ERROR);
        $physicalKey = json_encode([$entry['stockId'], $entry['sourceType'], $entry['sourceId']], JSON_THROW_ON_ERROR);
        if (isset($seen[$publicKey]) || isset($physical[$physicalKey])) throw new InvalidArgumentException('Duplicate public or physical product/location mapping.');
        $seen[$publicKey] = true; $physical[$physicalKey] = true;
    }
    return $value;
}

function catalogue_item(array $mapping, array $stock, ?int $quantity, ?int $reorder): array {
    $name = $stock['product_name'] ?? null;
    if (!valid_catalogue_text($name,180)) throw new RuntimeException('A mapped stock item lacks a usable name.');
    $active = ($stock['status'] ?? '') === 'active';
    $price = $active && $stock['price'] !== null ? pos_minor_amount($stock['price']) : null;
    $availability = 'unknown';
    if ($active && $price !== null && $quantity !== null && $quantity >= 0) {
        $availability = $quantity === 0 ? 'sold-out' : ($reorder !== null && $reorder >= 0 && $quantity <= $reorder ? 'low-stock' : 'in-stock');
    }
    return ['sku'=>$mapping['sku'],'locationId'=>$mapping['locationId'],'name'=>$name,'currency'=>'LKR','priceMinor'=>$price,'active'=>$active,'availability'=>$availability];
}

function catalogue_projection(array $items, string $date): array {
    usort($items, fn($a,$b)=>strcmp($a['sku'],$b['sku']) ?: strcmp($a['locationId'],$b['locationId']));
    return ['schemaVersion'=>1,'catalogueVersion'=>hash('sha256',json_encode([$date,$items], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        'generatedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'items'=>$items];
}

function catalogue_business_date(string $date): string {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) throw new InvalidArgumentException('Use a valid business date (YYYY-MM-DD).');
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Colombo'));
    if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('Use a valid business date (YYYY-MM-DD).');
    return $date;
}

function export_catalogue(PDO $pdo,array $mapping,string $date): array {
    $entries = validate_catalogue_mapping($mapping);
    catalogue_business_date($date);
    $stock = $pdo->prepare('SELECT id,product_name,price,status,current_stock,reorder_level FROM stock WHERE id=? AND deleted_at IS NULL');
    $branch = $pdo->prepare('SELECT id FROM branches WHERE id=? AND deleted_at IS NULL');
    $van = $pdo->prepare('SELECT id FROM vans WHERE id=? AND deleted_at IS NULL');
    $branchInventory = $pdo->prepare('SELECT quantity,reorder_level FROM branch_inventory WHERE branch_id=? AND stock_id=? AND deleted_at IS NULL');
    $vanInventory = $pdo->prepare('SELECT quantity FROM van_inventory WHERE van_id=? AND stock_id=? AND business_date=? AND deleted_at IS NULL');
    $items=[];
    foreach ($entries as $entry) {
        $stock->execute([$entry['stockId']]);
        $product=$stock->fetch();
        if (!$product) throw new RuntimeException('A mapped stock item no longer exists. Review the mapping.');
        $quantity=null; $reorder=null;
        if ($entry['sourceType'] === 'factory') {
            $quantity=$product['current_stock'] !== null ? (int)$product['current_stock'] : null;
            $reorder=$product['reorder_level'] !== null ? (int)$product['reorder_level'] : null;
        } elseif ($entry['sourceType'] === 'branch') {
            $branch->execute([$entry['sourceId']]);
            if (!$branch->fetchColumn()) throw new RuntimeException('A mapped branch does not exist.');
            $branchInventory->execute([$entry['sourceId'],$entry['stockId']]);
            $row=$branchInventory->fetch();
            if ($row) { $quantity=$row['quantity'] !== null ? (int)$row['quantity'] : null; $reorder=$row['reorder_level'] !== null ? (int)$row['reorder_level'] : null; }
        } else {
            $van->execute([$entry['sourceId']]);
            if (!$van->fetchColumn()) throw new RuntimeException('A mapped van does not exist.');
            $vanInventory->execute([$entry['sourceId'],$entry['stockId'],$date]);
            $row=$vanInventory->fetch();
            if ($row) $quantity=$row['quantity'] !== null ? (int)$row['quantity'] : null;
        }
        // A missing location balance never falls back to factory stock. Active
        // order holds reduce what may be offered, not the physical on-hand count.
        if ($quantity !== null && $quantity >= 0) {
            $held = inventory_reserved_quantity($pdo, $entry['stockId'], $entry['sourceType'], $entry['sourceId'], $date);
            if ($held > $quantity) {
                throw new RuntimeException('Reserved stock exceeds the physical balance. Reconcile inventory before publishing.');
            }
            $quantity -= $held;
        }
        $items[]=catalogue_item($entry,$product,$quantity,$reorder);
    }
    return catalogue_projection($items,$date);
}
