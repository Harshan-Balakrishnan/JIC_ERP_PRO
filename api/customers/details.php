<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'customers.view');
$id=(int)($_GET['id'] ?? 0);
if($id<=0){ echo json_encode(['status'=>'error','message'=>'Invalid customer']); exit; }
$stmt=$pdo->prepare('SELECT * FROM customers WHERE id=? AND deleted_at IS NULL');
$stmt->execute([$id]);
$customer=$stmt->fetch();
if(!$customer){ echo json_encode(['status'=>'error','message'=>'Customer not found']); exit; }
$sales=$pdo->prepare('SELECT id, invoice_no, sale_date, total_amount, paid_amount, payment_method FROM sales WHERE customer_id=? ORDER BY sale_date DESC LIMIT 20');
$sales->execute([$id]);
$points=$pdo->prepare('SELECT points_change, ledger_type, note, created_at FROM customer_loyalty_ledger WHERE customer_id=? ORDER BY id DESC LIMIT 20');
$points->execute([$id]);
echo json_encode(['status'=>'success','customer'=>$customer,'sales'=>$sales->fetchAll(),'loyalty'=>$points->fetchAll()]);
