<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/middleware/auth.php';

require_method('GET');
$user = require_permission($pdo, 'orders.view');

$allowedStatuses = ['pending_payment','payment_review','paid','preparing','ready','fulfilled','cancelled','expired','reconciliation_required'];
$status = trim((string)($_GET['status'] ?? ''));
if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
    json_response(['status' => 'error', 'message' => 'Invalid order status filter.'], 422);
}
$limit = filter_var($_GET['limit'] ?? 50, FILTER_VALIDATE_INT);
$limit = $limit === false ? 50 : max(1, min(100, $limit));
$afterId = filter_var($_GET['before_id'] ?? 0, FILTER_VALIDATE_INT);
$afterId = $afterId === false ? 0 : max(0, $afterId);
$isOwner = in_array(($user['role_name'] ?? ''), ['Owner','Super Admin'], true);
$branchId = (int)($user['branch_id'] ?? 0);

$where = [];
$params = [];
if (!$isOwner) {
    if ($branchId <= 0) json_response(['status' => 'error', 'message' => 'Your account is not assigned to a branch.'], 403);
    $where[] = 'o.branch_id=?';
    $params[] = $branchId;
}
if ($status !== '') {
    $where[] = 'o.status=?';
    $params[] = $status;
}
if ($afterId > 0) {
    $where[] = 'o.id<?';
    $params[] = $afterId;
}
$sql = 'SELECT o.id,o.order_no,o.channel,o.branch_id,b.name AS branch_name,o.customer_name,o.customer_phone,
               o.currency,o.subtotal_minor,o.total_minor,o.status,o.expires_at,o.created_at,o.sale_id
        FROM online_orders o
        JOIN branches b ON b.id=o.branch_id';
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY o.id DESC LIMIT ' . $limit;

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $orders = $stmt->fetchAll();
    $ids = array_map(static fn(array $row): int => (int)$row['id'], $orders);
    $itemsByOrder = [];
    if ($ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $itemStmt = $pdo->prepare("SELECT order_id,product_name,quantity,unit_price_minor,line_total_minor FROM online_order_items WHERE order_id IN ({$marks}) ORDER BY order_id,id");
        $itemStmt->execute($ids);
        foreach ($itemStmt->fetchAll() as $item) {
            $id = (int)$item['order_id'];
            $itemsByOrder[$id][] = [
                'productName' => $item['product_name'],
                'quantity' => (int)$item['quantity'],
                'unitPriceMinor' => (int)$item['unit_price_minor'],
                'lineTotalMinor' => (int)$item['line_total_minor'],
            ];
        }
    }
    $result = array_map(static function (array $row) use ($itemsByOrder): array {
        $id = (int)$row['id'];
        return [
            'orderId' => $id,
            'orderNumber' => $row['order_no'],
            'channel' => $row['channel'],
            'branchId' => (int)$row['branch_id'],
            'branchName' => $row['branch_name'],
            'customerName' => $row['customer_name'],
            'customerPhone' => $row['customer_phone'],
            'currency' => $row['currency'],
            'subtotalMinor' => (int)$row['subtotal_minor'],
            'totalMinor' => (int)$row['total_minor'],
            'status' => $row['status'],
            'expiresAt' => (new DateTimeImmutable((string)$row['expires_at'], new DateTimeZone('UTC')))->format('Y-m-d\\TH:i:s\\Z'),
            'createdAt' => $row['created_at'],
            'saleId' => $row['sale_id'] === null ? null : (int)$row['sale_id'],
            'items' => $itemsByOrder[$id] ?? [],
        ];
    }, $orders);
    json_response(['status' => 'success', 'data' => $result, 'nextBeforeId' => $orders ? (int)end($orders)['id'] : null]);
} catch (Throwable $e) {
    error_log('Online order list failed: ' . get_class($e));
    json_response(['status' => 'error', 'message' => 'Online orders are temporarily unavailable.'], 503);
}
