<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/helpers/catalogue_export.php';
require_once __DIR__ . '/../app/helpers/inventory.php';
if (getenv('JIC_SYNTHETIC_CI_DB') !== '1') {
    fwrite(STDERR,"This test is restricted to the isolated synthetic CI database.\n"); exit(2);
}
$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=jic_phase2_ci;charset=utf8mb4','root','jic_ci_only',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false
]);
function check_db(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
// Temporary tables and synthetic rows only; no business database or persistent schema changes.
$pdo->exec('CREATE TEMPORARY TABLE pos_sale_requests (cashier_id BIGINT UNSIGNED NOT NULL, request_key CHAR(36) NOT NULL, request_hash CHAR(64) NOT NULL, sale_id BIGINT UNSIGNED NULL, result_json MEDIUMTEXT NULL, completed_at TIMESTAMP NULL DEFAULT NULL, PRIMARY KEY(cashier_id,request_key)) ENGINE=InnoDB');
$key='12345678-1234-1234-1234-123456789abc';
$digest=hash('sha256','synthetic-intent');
$pdo->beginTransaction();
check_db(pos_request_claim($pdo,1,$key,$digest)===null,'new claim');
pos_request_complete($pdo,1,$key,10,['status'=>'success','invoice_no'=>'TEST-01','sale_id'=>10]);
$pdo->commit();
$pdo->beginTransaction();
check_db(pos_request_claim($pdo,1,$key,$digest)['sale_id']===10,'committed replay');
$pdo->commit();
$pdo->beginTransaction();
try { pos_request_claim($pdo,1,$key,hash('sha256','different-intent')); throw new RuntimeException('conflict not rejected'); }
catch(PosRequestConflict $e) { $pdo->rollBack(); }
$other='12345678-1234-1234-1234-123456789abd';
$pdo->beginTransaction();check_db(pos_request_claim($pdo,1,$other,$digest)===null,'second new claim');$pdo->rollBack();
$pdo->beginTransaction();check_db(pos_request_claim($pdo,1,$other,$digest)===null,'rollback leaves no completed claim');$pdo->rollBack();

$pdo->exec('CREATE TEMPORARY TABLE stock (id INT PRIMARY KEY, product_name VARCHAR(180), price DECIMAL(12,2), status VARCHAR(20), current_stock INT, reorder_level INT, deleted_at DATETIME NULL)');
$pdo->exec('CREATE TEMPORARY TABLE branches (id INT PRIMARY KEY, deleted_at DATETIME NULL)');
$pdo->exec('CREATE TEMPORARY TABLE vans (id INT PRIMARY KEY, deleted_at DATETIME NULL)');
$pdo->exec('CREATE TEMPORARY TABLE branch_inventory (branch_id INT, stock_id INT, quantity INT, reorder_level INT, deleted_at DATETIME NULL, UNIQUE KEY uq_test_branch_stock (branch_id,stock_id))');
$pdo->exec('CREATE TEMPORARY TABLE van_inventory (van_id INT, stock_id INT, quantity INT, business_date DATE, deleted_at DATETIME NULL)');
$pdo->exec("INSERT INTO stock VALUES (1,'Test cup',125.25,'active',100,5,NULL)");
$pdo->exec('INSERT INTO branches VALUES (2,NULL)');
$pdo->exec('INSERT INTO vans VALUES (3,NULL)');
$pdo->exec("INSERT INTO van_inventory VALUES (3,1,0,'2026-12-03',NULL)");
$mapping=[['sku'=>'TEST-CUP','locationId'=>'TEST-SHOP','stockId'=>1,'sourceType'=>'branch','sourceId'=>2],['sku'=>'TEST-CUP','locationId'=>'TEST-VAN','stockId'=>1,'sourceType'=>'van','sourceId'=>3]];
$projection=export_catalogue($pdo,$mapping,'2026-12-03');
check_db($projection['items'][0]['availability']==='unknown','no fallback to factory when branch row missing');
check_db($projection['items'][1]['availability']==='sold-out','van zero quantity is authoritative');
check_db($projection['items'][0]['priceMinor']===12525,'decimal price');
$pdo->exec("CREATE TEMPORARY TABLE online_orders (id BIGINT PRIMARY KEY, status VARCHAR(40), expires_at DATETIME)");
$pdo->exec("CREATE TEMPORARY TABLE online_order_items (order_id BIGINT, stock_id INT, stock_location_type VARCHAR(20), stock_location_id INT NULL, stock_business_date DATE NULL, quantity INT)");
$pdo->exec("INSERT INTO online_orders VALUES
 (1,'pending_payment',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE)),
 (2,'pending_payment',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)),
 (3,'paid',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)),
 (4,'fulfilled',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE)),
 (5,'paid',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE))");
$pdo->exec("INSERT INTO online_order_items VALUES
 (1,1,'branch',2,NULL,2),(2,1,'branch',2,NULL,7),(3,1,'branch',2,NULL,3),
 (4,1,'branch',2,NULL,4),(5,1,'branch',3,NULL,9)");
check_db(inventory_reserved_quantity($pdo,1,'branch',2)===5,'only live and paid reservations reduce available stock');
inventory_assert_available_after_change($pdo,'branch',2,1,5);
$blocked=false;
try { inventory_assert_available_after_change($pdo,'branch',2,1,4); }
catch(RuntimeException $e) { $blocked=true; }
check_db($blocked,'inventory cannot be reduced below active order holds');
$pdo->exec('INSERT INTO branch_inventory VALUES (2,1,10,5,NULL)');
$projection=export_catalogue($pdo,$mapping,'2026-12-03');
check_db($projection['items'][0]['availability']==='low-stock','catalogue subtracts live and paid holds from physical stock');
$pdo->exec('UPDATE branch_inventory SET quantity=5 WHERE branch_id=2 AND stock_id=1');
$projection=export_catalogue($pdo,$mapping,'2026-12-03');
check_db($projection['items'][0]['availability']==='sold-out','fully reserved stock is not advertised as available');
$pdo->exec('UPDATE branch_inventory SET quantity=4 WHERE branch_id=2 AND stock_id=1');
$blocked=false;
try { export_catalogue($pdo,$mapping,'2026-12-03'); }
catch(RuntimeException $e) { $blocked=true; }
check_db($blocked,'catalogue publication fails closed when holds exceed physical stock');
$pdo->exec('UPDATE branch_inventory SET quantity=10 WHERE branch_id=2 AND stock_id=1');
$pdo->beginTransaction();
$blocked=false;
try { add_location_stock($pdo,'branch',2,1,-6); }
catch(RuntimeException $e) { $blocked=true; }
check_db($blocked,'shared inventory helper blocks a sale that would consume held stock');
$pdo->rollBack();
$pdo->beginTransaction();
check_db(add_location_stock($pdo,'branch',2,1,-5)===5,'sale may consume only unreserved stock');
$pdo->rollBack();
$pdo->beginTransaction();
$blocked=false;
try { set_location_stock($pdo,'branch',2,1,4); }
catch(RuntimeException $e) { $blocked=true; }
check_db($blocked,'physical count cannot overwrite reserved quantity');
$pdo->rollBack();

echo "Synthetic MySQL request ledger, catalogue and stock-hold checks passed\n";
