<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/config/db.php';
require_once __DIR__ . '/../app/helpers/online_orders.php';

try {
    $count = online_order_expire_due($pdo, 100);
    fwrite(STDOUT, 'Expired unpaid online orders: ' . $count . PHP_EOL);
} catch (Throwable $e) {
    error_log('Online order expiry worker failed: ' . get_class($e));
    fwrite(STDERR, "Expiry worker failed; no order was reported as completed.\n");
    exit(1);
}
