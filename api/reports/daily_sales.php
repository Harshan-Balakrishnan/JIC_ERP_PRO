<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_method('GET');
require_permission($pdo, 'reports.sales');
$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$stmt = $pdo->prepare('SELECT COUNT(*) invoices, COALESCE(SUM(total_amount-COALESCE(returned_amount,0)),0) sales_total, COALESCE(SUM(GREATEST(paid_amount-COALESCE(returned_amount,0),0)),0) paid_total, COALESCE(SUM(discount_amount),0) discount_total FROM sales WHERE DATE(sale_date)=? AND sale_status IN ("completed","returned") AND deleted_at IS NULL');
$stmt->execute([$date]); $summary = $stmt->fetch();
$stmt = $pdo->prepare('SELECT si.product_name, SUM(si.qty-COALESCE(si.returned_qty,0)) qty, SUM(si.unit_price*(si.qty-COALESCE(si.returned_qty,0))) total FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE DATE(s.sale_date)=? AND s.sale_status IN ("completed","returned") AND s.deleted_at IS NULL GROUP BY si.stock_id, si.product_name HAVING qty > 0 ORDER BY qty DESC LIMIT 20');
$stmt->execute([$date]); $products = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT s.invoice_no, s.sale_date, s.total_amount, COALESCE(s.returned_amount,0) returned_amount, (s.total_amount-COALESCE(s.returned_amount,0)) net_amount, s.payment_method, s.sale_status, u.full_name cashier FROM sales s JOIN users u ON u.id=s.cashier_id WHERE DATE(s.sale_date)=? AND s.deleted_at IS NULL ORDER BY s.sale_date DESC LIMIT 50');
$stmt->execute([$date]); $invoices = $stmt->fetchAll();
echo json_encode(['status'=>'success','date'=>$date,'summary'=>$summary,'products'=>$products,'invoices'=>$invoices]);
