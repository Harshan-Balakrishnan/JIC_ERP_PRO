<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'customers.view');
$total=(int)$pdo->query('SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL')->fetchColumn();
$loyalty=(int)$pdo->query('SELECT COALESCE(SUM(loyalty_points),0) FROM customers WHERE deleted_at IS NULL')->fetchColumn();
$top=$pdo->query('SELECT customer_code, full_name, phone, total_spent, visit_count FROM customers WHERE deleted_at IS NULL ORDER BY total_spent DESC LIMIT 10')->fetchAll();
echo json_encode(['status'=>'success','total_customers'=>$total,'total_loyalty_points'=>$loyalty,'top_customers'=>$top]);
