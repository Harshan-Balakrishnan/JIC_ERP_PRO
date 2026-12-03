<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';

try {
    require_permission($pdo, 'dashboard.view');

    /**
     * Read live schema columns before using optional fields. Some older JIC
     * installations predate optional removal-marker/status and multilingual name columns.
     * This keeps the dashboard compatible without altering the database.
     */
    $getColumns = static function (string $table) use ($pdo): array {
        if (!in_array($table, ['stock', 'users'], true)) {
            throw new RuntimeException('Unsupported dashboard table.');
        }
        $result = $pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC);
        $columns = [];
        foreach ($result as $column) {
            $columns[strtolower((string)$column['Field'])] = true;
        }
        if (!$columns) {
            throw new RuntimeException('The required table "' . $table . '" is missing or has no accessible columns.');
        }
        return $columns;
    };

    $stockColumns = $getColumns('stock');
    $userColumns = $getColumns('users');

    foreach (['product_name', 'current_stock', 'reorder_level'] as $required) {
        if (!isset($stockColumns[$required])) {
            throw new RuntimeException('The stock table is missing required column "' . $required . '". Check the database schema before applying migrations.');
        }
    }

    $activeStockWhere = [];
    if (isset($stockColumns['deleted_at'])) $activeStockWhere[] = 'deleted_at IS NULL';
    if (isset($stockColumns['status'])) $activeStockWhere[] = "status = 'active'";
    $stockWhere = $activeStockWhere ? implode(' AND ', $activeStockWhere) : '1=1';

    $activeUserWhere = [];
    if (isset($userColumns['deleted_at'])) $activeUserWhere[] = 'deleted_at IS NULL';
    if (isset($userColumns['status'])) $activeUserWhere[] = "status = 'active'";
    $userWhere = $activeUserWhere ? implode(' AND ', $activeUserWhere) : '1=1';

    $priceColumn = null;
    foreach (['price', 'selling_price', 'unit_price', 'retail_price'] as $candidate) {
        if (isset($stockColumns[$candidate])) { $priceColumn = $candidate; break; }
    }

    $totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM stock WHERE {$stockWhere}")->fetchColumn();
    $stockValue = $priceColumn === null
        ? null
        : (float)$pdo->query("SELECT COALESCE(SUM(current_stock * `{$priceColumn}`), 0) FROM stock WHERE {$stockWhere}")->fetchColumn();
    $lowStockCount = (int)$pdo->query("SELECT COUNT(*) FROM stock WHERE {$stockWhere} AND current_stock <= reorder_level")->fetchColumn();
    $activeUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE {$userWhere}")->fetchColumn();

    $nameTa = isset($stockColumns['product_name_ta']) ? 'product_name_ta' : 'NULL AS product_name_ta';
    $nameSi = isset($stockColumns['product_name_si']) ? 'product_name_si' : 'NULL AS product_name_si';
    $sql = "SELECT product_name, {$nameTa}, {$nameSi}, current_stock, reorder_level
            FROM stock WHERE {$stockWhere} AND current_stock <= reorder_level
            ORDER BY current_stock ASC, product_name ASC LIMIT 10";
    $products = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['status' => 'success', 'data' => [
        'total_products' => $totalProducts,
        'stock_value' => $stockValue,
        'stock_value_available' => $priceColumn !== null,
        'low_stock_count' => $lowStockCount,
        'active_users' => $activeUsers,
        'low_stock_products' => $products,
        'schema_compatibility' => [
            'stock_status_filter' => isset($stockColumns['status']),
            'stock_soft_delete_filter' => isset($stockColumns['deleted_at']),
            'multilingual_product_names' => isset($stockColumns['product_name_ta']) && isset($stockColumns['product_name_si']),
            'stock_value_available' => $priceColumn !== null
        ]
    ]], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    error_log('JIC dashboard stats failed: ' . $e->getMessage());
    http_response_code(500);
    $debug = function_exists('env_bool') ? env_bool('APP_DEBUG', false) : false;
    echo json_encode([
        'status' => 'error',
        'message' => $debug ? ('Dashboard data query failed: ' . $e->getMessage()) : 'Dashboard data could not be loaded. Check the ERP PHP error log.',
        'error_id' => 'JIC-DASHBOARD-STATS'
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}
