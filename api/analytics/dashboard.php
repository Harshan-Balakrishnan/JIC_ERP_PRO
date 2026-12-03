<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_permission($pdo, 'analytics.view');
require_method('GET');
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo = $_GET['date_to'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) || $dateFrom > $dateTo) json_response(['status'=>'error','message'=>'Invalid date range'], 422);
$params = [':from'=>$dateFrom, ':to'=>$dateTo];
function scalar_q(PDO $pdo, string $sql, array $params): float { $stmt=$pdo->prepare($sql); $stmt->execute($params); return (float)$stmt->fetchColumn(); }
function rows_q(PDO $pdo, string $sql, array $params=[]): array { $stmt=$pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll(); }
$totalSales = scalar_q($pdo, "SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE(sale_date) BETWEEN :from AND :to AND deleted_at IS NULL AND sale_status='completed'", $params);
$totalExpenses = scalar_q($pdo, "SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN :from AND :to AND deleted_at IS NULL", $params);
$cogs = scalar_q($pdo, "SELECT COALESCE(SUM(si.qty * si.cost_price),0) FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE DATE(s.sale_date) BETWEEN :from AND :to AND s.deleted_at IS NULL AND s.sale_status='completed'", $params);
$stockValue = scalar_q($pdo, "SELECT COALESCE(SUM(current_stock * cost_price),0) FROM stock WHERE deleted_at IS NULL", []);
$salesTrend = rows_q($pdo, "SELECT DATE(sale_date) sale_date, COALESCE(SUM(total_amount),0) total_sales FROM sales WHERE DATE(sale_date) BETWEEN :from AND :to AND deleted_at IS NULL AND sale_status='completed' GROUP BY DATE(sale_date) ORDER BY sale_date", $params);
$topProducts = rows_q($pdo, "SELECT si.product_name, COALESCE(SUM(si.qty),0) qty_sold, COALESCE(SUM(si.line_total),0) total_sales FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE DATE(s.sale_date) BETWEEN :from AND :to AND s.deleted_at IS NULL AND s.sale_status='completed' GROUP BY si.stock_id, si.product_name ORDER BY qty_sold DESC LIMIT 10", $params);
$lowStock = rows_q($pdo, "SELECT product_name, product_name_ta, product_name_si, current_stock, reorder_level, (current_stock * cost_price) stock_value FROM stock WHERE deleted_at IS NULL AND current_stock <= reorder_level ORDER BY current_stock ASC LIMIT 15");
json_response(['status'=>'success','date_from'=>$dateFrom,'date_to'=>$dateTo,'kpis'=>['total_sales'=>$totalSales,'total_expenses'=>$totalExpenses,'cogs'=>$cogs,'gross_profit'=>$totalSales-$cogs,'net_profit'=>$totalSales-$cogs-$totalExpenses,'stock_value'=>$stockValue],'sales_trend'=>$salesTrend,'top_products'=>$topProducts,'low_stock'=>$lowStock]);
