<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/helpers/online_orders.php';

if (getenv('JIC_SYNTHETIC_CI_DB') !== '1') {
    fwrite(STDERR, "This test is restricted to an isolated synthetic CI database.\n");
    exit(2);
}

const TEST_DB = 'jic_online_orders_ci';
const TEST_DSN = 'mysql:host=127.0.0.1;port=3306;dbname=' . TEST_DB . ';charset=utf8mb4';

function order_db(): PDO {
    return new PDO(TEST_DSN, 'root', 'jic_ci_only', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
function order_db_check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
}
function order_db_rejects(callable $operation, string $message): void {
    try { $operation(); }
    catch (InvalidArgumentException | RuntimeException $e) { return; }
    throw new RuntimeException('FAIL: expected rejection: ' . $message);
}
function order_db_intent(string $requestId, int $quantity, string $productId = 'web-cup', string $name = 'Test Customer'): array {
    return online_order_normalize_intent([
        'requestId' => $requestId,
        'locationId' => 'SHOP-A',
        'customerName' => $name,
        'customerPhone' => '+94771234567',
        'customerNote' => '',
        'items' => [['productId' => $productId, 'quantity' => $quantity]],
    ]);
}
function order_db_mapping(): array {
    return [
        ['sku'=>'CUP-001','locationId'=>'SHOP-A','stockId'=>1,'sourceType'=>'branch','sourceId'=>10],
        ['sku'=>'RACE-001','locationId'=>'SHOP-A','stockId'=>2,'sourceType'=>'branch','sourceId'=>10],
    ];
}
function order_db_bindings(): array {
    return [
        'website' => [
            ['productId'=>'web-cup','sku'=>'CUP-001'],
            ['productId'=>'race-cup','sku'=>'RACE-001'],
        ],
        'android' => [
            ['productId'=>'android-cup','sku'=>'CUP-001'],
        ],
    ];
}
function order_db_create(PDO $pdo, string $requestId, int $quantity, string $productId = 'web-cup', string $uid = 'customer-1'): array {
    $intent = order_db_intent($requestId, $quantity, $productId);
    $resolved = online_order_resolve_items('website', $intent, order_db_mapping(), order_db_bindings());
    return online_order_create($pdo, [
        'project_id'=>'test-jic-website',
        'uid'=>$uid,
    ], 'website', $intent, $resolved, 15);
}
function order_db_worker(string $requestId): never {
    $pdo = order_db();
    try {
        order_db_create($pdo, $requestId, 4, 'race-cup', 'race-' . substr($requestId, -4));
        echo "created\n";
        exit(0);
    } catch (RuntimeException $e) {
        if (str_contains(strtolower($e->getMessage()), 'enough available stock')) {
            echo "rejected\n";
            exit(0);
        }
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
}

if (($argv[1] ?? '') === '--worker') {
    order_db_worker((string)($argv[2] ?? ''));
}

$admin = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', 'jic_ci_only', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$admin->exec('DROP DATABASE IF EXISTS ' . TEST_DB);
$admin->exec('CREATE DATABASE ' . TEST_DB . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

try {
    $pdo = order_db();
    $schema = [
        "CREATE TABLE users (id INT PRIMARY KEY) ENGINE=InnoDB",
        "CREATE TABLE branches (id INT PRIMARY KEY, type VARCHAR(40) NOT NULL, status VARCHAR(20) NOT NULL, deleted_at DATETIME NULL) ENGINE=InnoDB",
        "CREATE TABLE stock (id INT PRIMARY KEY, product_name VARCHAR(180) NOT NULL, price DECIMAL(12,2) NOT NULL, cost_price DECIMAL(12,2) NOT NULL, status VARCHAR(20) NOT NULL, deleted_at DATETIME NULL) ENGINE=InnoDB",
        "CREATE TABLE sales (id BIGINT PRIMARY KEY AUTO_INCREMENT) ENGINE=InnoDB",
        "CREATE TABLE branch_inventory (branch_id INT NOT NULL, stock_id INT NOT NULL, quantity INT NOT NULL, deleted_at DATETIME NULL, PRIMARY KEY(branch_id,stock_id)) ENGINE=InnoDB",
        "CREATE TABLE online_orders (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_no VARCHAR(45) NOT NULL UNIQUE,
            channel ENUM('website','android') NOT NULL,
            firebase_project_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            firebase_uid VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            branch_id INT NOT NULL,
            fulfilment_type ENUM('pickup') NOT NULL DEFAULT 'pickup',
            customer_name VARCHAR(150) NOT NULL,
            customer_phone VARCHAR(30) NOT NULL,
            customer_note VARCHAR(255) NULL,
            currency CHAR(3) CHARACTER SET ascii NOT NULL DEFAULT 'LKR',
            subtotal_minor BIGINT UNSIGNED NOT NULL,
            total_minor BIGINT UNSIGNED NOT NULL,
            status ENUM('pending_payment','payment_review','paid','preparing','ready','fulfilled','cancelled','expired','reconciliation_required') NOT NULL DEFAULT 'pending_payment',
            expires_at DATETIME NOT NULL,
            payment_verified_by INT NULL,
            payment_verified_at DATETIME NULL,
            sale_id BIGINT NULL UNIQUE,
            fulfilled_at DATETIME NULL,
            cancelled_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_online_order_customer (firebase_project_id,firebase_uid,created_at),
            INDEX idx_online_order_status_expiry (status,expires_at),
            INDEX idx_online_order_branch_date (branch_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE online_order_items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id BIGINT UNSIGNED NOT NULL,
            stock_id INT NOT NULL,
            sku VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            product_name VARCHAR(180) NOT NULL,
            public_location_id VARCHAR(80) NOT NULL,
            stock_location_type ENUM('factory','branch','van') NOT NULL,
            stock_location_id INT NULL,
            stock_business_date DATE NULL,
            quantity INT UNSIGNED NOT NULL,
            unit_price_minor BIGINT UNSIGNED NOT NULL,
            unit_cost_minor BIGINT UNSIGNED NOT NULL,
            line_total_minor BIGINT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_online_order_item_stock_location (stock_id,stock_location_type,stock_location_id,stock_business_date),
            INDEX idx_online_order_item_order (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE online_order_requests (
            channel ENUM('website','android') NOT NULL,
            firebase_project_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            firebase_uid VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            request_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            order_id BIGINT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(channel,firebase_project_id,firebase_uid,request_id),
            INDEX idx_online_order_request_order(order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE online_order_payments (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id BIGINT UNSIGNED NOT NULL,
            payment_method ENUM('bank_transfer') NOT NULL DEFAULT 'bank_transfer',
            bank_reference VARCHAR(120) NOT NULL,
            reference_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            amount_minor BIGINT UNSIGNED NOT NULL,
            currency CHAR(3) CHARACTER SET ascii NOT NULL DEFAULT 'LKR',
            status ENUM('verified','reversed','late_review') NOT NULL DEFAULT 'verified',
            verified_by INT NOT NULL,
            verified_at DATETIME NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_online_order_bank_reference(reference_hash),
            UNIQUE KEY uq_online_order_payment_once(order_id),
            INDEX idx_online_order_payment_status(status,verified_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE online_order_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id BIGINT UNSIGNED NOT NULL,
            event_type VARCHAR(60) NOT NULL,
            actor_user_id INT NULL,
            event_data JSON NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_online_order_event_order_date(order_id,created_at),
            INDEX idx_online_order_event_type_date(event_type,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    foreach ($schema as $sql) $pdo->exec($sql);
    $pdo->exec("INSERT INTO users(id) VALUES(1)");
    $pdo->exec("INSERT INTO branches(id,type,status) VALUES(10,'retail_shop','active')");
    $pdo->exec("INSERT INTO stock(id,product_name,price,cost_price,status) VALUES
        (1,'Test cup',125.25,60.00,'active'),
        (2,'Race cup',50.00,20.00,'active')");
    $pdo->exec("INSERT INTO branch_inventory(branch_id,stock_id,quantity) VALUES(10,1,5),(10,2,5)");

    $requestA='12345678-1234-1234-1234-123456789001';
    $first=order_db_create($pdo,$requestA,3);
    order_db_check($first['status']==='pending_payment' && $first['totalMinor']===37575,'create order at exact LKR minor-unit price');
    order_db_check($first['duplicate']===false,'first order is not a replay');
    $orderId=(int)$first['orderId'];

    $replay=order_db_create($pdo,$requestA,3);
    order_db_check($replay['duplicate']===true && $replay['orderId']===$orderId,'same request returns original order');
    order_db_rejects(static fn()=>order_db_create($pdo,$requestA,2),'same request ID cannot change order intent');

    order_db_rejects(static fn()=>order_db_create($pdo,'12345678-1234-1234-1234-123456789002',3),'reserved stock prevents overselling');
    $stock=(int)$pdo->query('SELECT quantity FROM branch_inventory WHERE branch_id=10 AND stock_id=1')->fetchColumn();
    order_db_check($stock===5,'creating an order does not deduct physical stock');
    order_db_check(inventory_reserved_quantity($pdo,1,'branch',10)===3,'pending order holds its exact quantity');

    order_db_rejects(static fn()=>online_order_verify_bank_payment($pdo,$orderId,'BANKREF0001',37574,1),'wrong credited amount rejected');
    $paid=online_order_verify_bank_payment($pdo,$orderId,'BANKREF0001',37575,1);
    order_db_check($paid['status']==='paid' && empty($paid['duplicate']),'exact bank credit verifies payment');
    $paidReplay=online_order_verify_bank_payment($pdo,$orderId,'BANKREF-0001',37575,1);
    order_db_check(!empty($paidReplay['duplicate']),'same bank verification replay is idempotent');
    order_db_check(inventory_reserved_quantity($pdo,1,'branch',10)===3,'paid order continues to reserve stock');

    $second=order_db_create($pdo,'12345678-1234-1234-1234-123456789003',2);
    $secondId=(int)$second['orderId'];
    order_db_rejects(static fn()=>online_order_verify_bank_payment($pdo,$secondId,'BANKREF0001',25050,1),'bank reference cannot be reused on another order');
    $pdo->prepare('UPDATE online_orders SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE) WHERE id=?')->execute([$secondId]);
    order_db_check(online_order_expire_due($pdo,20)===1,'unpaid expired order is released');
    order_db_check(inventory_reserved_quantity($pdo,1,'branch',10)===3,'expired order no longer holds stock');

    $third=order_db_create($pdo,'12345678-1234-1234-1234-123456789004',2);
    order_db_check($third['status']==='pending_payment','released stock becomes available to a new request');
    order_db_check(inventory_reserved_quantity($pdo,1,'branch',10)===5,'active paid and pending holds aggregate correctly');

    $customerStatus=online_order_customer_status($pdo,['project_id'=>'test-jic-website','uid'=>'customer-1'],$first['orderNumber']);
    order_db_check(count($customerStatus['items'])===1 && $customerStatus['items'][0]['quantity']===3,'customer status returns only order line snapshot');
    order_db_rejects(static fn()=>online_order_customer_status($pdo,['project_id'=>'test-jic-website','uid'=>'someone-else'],$first['orderNumber']),'customer cannot read another UID order');

    // Two independent PHP processes race to reserve four units from five.
    $workers=[];
    foreach (['12345678-1234-1234-1234-123456789101','12345678-1234-1234-1234-123456789102'] as $requestId) {
        $pipes=[];
        $process=proc_open([PHP_BINARY,__FILE__,'--worker',$requestId],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($process)) throw new RuntimeException('Unable to start online-order race worker.');
        fclose($pipes[0]);
        $workers[]=[$process,$pipes];
    }
    $outcomes=[];
    foreach($workers as [$process,$pipes]) {
        $outcomes[]=trim(stream_get_contents($pipes[1]));
        $error=stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        order_db_check(proc_close($process)===0,'race worker failed: '.$error);
    }
    sort($outcomes);
    order_db_check($outcomes===['created','rejected'],'only one competing order may reserve the remaining stock');
    order_db_check(inventory_reserved_quantity($pdo,2,'branch',10)===4,'concurrent orders never reserve more than physical stock');
    order_db_check((int)$pdo->query('SELECT quantity FROM branch_inventory WHERE branch_id=10 AND stock_id=2')->fetchColumn()===5,'concurrent holds do not deduct physical stock');

    order_db_rejects(
        static fn()=>set_location_stock($pdo,'branch',10,1,4),
        'absolute stock count cannot reduce physical stock below active holds'
    );
    order_db_rejects(
        static fn()=>add_location_stock($pdo,'branch',10,1,-1),
        'negative stock adjustment cannot consume held inventory'
    );

    // Missing or partially-applied reservation tables must not fail open.
    $admin->exec('DROP DATABASE IF EXISTS jic_partial_schema_ci');
    $admin->exec('CREATE DATABASE jic_partial_schema_ci CHARACTER SET utf8mb4');
    $partial = new PDO('mysql:host=127.0.0.1;port=3306;dbname=jic_partial_schema_ci;charset=utf8mb4','root','jic_ci_only',[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
    $partial->exec('CREATE TABLE online_orders(id INT PRIMARY KEY) ENGINE=InnoDB');
    putenv('JIC_PUBLIC_ORDER_API_ENABLED=false');
    order_db_rejects(
        static fn()=>inventory_reserved_quantity($partial,1,'branch',10),
        'partial reservation schema blocks stock operations'
    );
    $partial = null;
    $admin->exec('DROP DATABASE jic_partial_schema_ci');
    $admin->exec('CREATE DATABASE jic_partial_schema_ci CHARACTER SET utf8mb4');
    $empty = new PDO('mysql:host=127.0.0.1;port=3306;dbname=jic_partial_schema_ci;charset=utf8mb4','root','jic_ci_only',[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
    putenv('JIC_PUBLIC_ORDER_API_ENABLED=true');
    order_db_rejects(
        static fn()=>inventory_reserved_quantity($empty,1,'branch',10),
        'enabled online order API cannot run without reservation tables'
    );
    putenv('JIC_PUBLIC_ORDER_API_ENABLED=false');
    order_db_check(inventory_reserved_quantity($empty,1,'branch',10)===0,'legacy POS may continue only when both reservation tables are absent and API is disabled');
    $empty = null;
    $admin->exec('DROP DATABASE jic_partial_schema_ci');

    echo "Online order MySQL integration, idempotency, payment replay, expiry, stock adjustment and concurrency tests passed\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS ' . TEST_DB);
}
