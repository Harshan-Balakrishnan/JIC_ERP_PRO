<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'purchases.view');
$stmt=$pdo->query('SELECT po.id, po.po_no, po.order_date, s.supplier_name, b.name AS branch_name, po.total_amount, po.paid_amount, po.balance_amount, po.payment_status, po.po_status FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id JOIN branches b ON b.id=po.branch_id WHERE po.deleted_at IS NULL ORDER BY po.id DESC LIMIT 100');
echo json_encode(['status'=>'success','data'=>$stmt->fetchAll()]);
