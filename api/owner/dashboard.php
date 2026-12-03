<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_method('GET');
$user = require_permission($pdo, 'owner.dashboard');
$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$sales = $pdo->prepare('SELECT
  COUNT(*) invoices,
  COALESCE(SUM(CASE WHEN sale_status<>"cancelled" THEN GREATEST(total_amount-COALESCE(returned_amount,0),0) ELSE 0 END),0) net_sales,
  COALESCE(SUM(CASE WHEN payment_method="cash" AND sale_status<>"cancelled" THEN GREATEST(total_amount-COALESCE(returned_amount,0),0) ELSE 0 END),0) cash_sales,
  COALESCE(SUM(CASE WHEN payment_method="card" AND sale_status<>"cancelled" THEN GREATEST(total_amount-COALESCE(returned_amount,0),0) ELSE 0 END),0) card_sales,
  COALESCE(SUM(CASE WHEN payment_method="online" AND sale_status<>"cancelled" THEN GREATEST(total_amount-COALESCE(returned_amount,0),0) ELSE 0 END),0) online_sales,
  COALESCE(SUM(COALESCE(returned_amount,0)),0) refunds,
  COALESCE(SUM(CASE WHEN sale_status="cancelled" THEN total_amount ELSE 0 END),0) cancelled_amount
 FROM sales WHERE DATE(sale_date)=? AND deleted_at IS NULL');
$sales->execute([$date]);
$salesData = $sales->fetch() ?: [];
$branch = $pdo->prepare('SELECT COALESCE(b.branch_name,b.name) branch_name, COALESCE(SUM(CASE WHEN s.sale_status<>"cancelled" THEN GREATEST(s.total_amount-COALESCE(s.returned_amount,0),0) ELSE 0 END),0) net_sales FROM branches b LEFT JOIN sales s ON s.branch_id=b.id AND DATE(s.sale_date)=? AND s.deleted_at IS NULL WHERE b.deleted_at IS NULL GROUP BY b.id ORDER BY net_sales DESC');
$branch->execute([$date]);
$van = $pdo->prepare('SELECT v.van_name, COALESCE(SUM(vc.cash_sales+vc.card_sales+vc.online_sales),0) sales, COALESCE(SUM(vc.expenses),0) expenses, COALESCE(SUM(vc.handed_over_amount),0) handed_over FROM vans v LEFT JOIN van_collections vc ON vc.van_id=v.id AND vc.business_date=? WHERE v.deleted_at IS NULL GROUP BY v.id ORDER BY sales DESC');
$van->execute([$date]);
$expenses = $pdo->prepare('SELECT COALESCE(SUM(amount),0) total_expenses, COUNT(*) expense_count FROM expenses WHERE expense_date=? AND deleted_at IS NULL');
$expenses->execute([$date]);
$expenseData = $expenses->fetch() ?: [];
$profit = $pdo->prepare('SELECT COALESCE(SUM((si.unit_price-si.cost_price)*(si.qty-COALESCE(si.returned_qty,0))),0) gross_margin FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE DATE(s.sale_date)=? AND s.sale_status<>"cancelled" AND s.deleted_at IS NULL');
$profit->execute([$date]);
$lowStock = $pdo->query('SELECT id, product_name, product_name_ta, product_name_si, current_stock, reorder_level FROM stock WHERE deleted_at IS NULL AND status="active" AND current_stock <= reorder_level ORDER BY current_stock ASC LIMIT 20')->fetchAll();
$prod = $pdo->query('SELECT status, COUNT(*) count FROM production_batches GROUP BY status')->fetchAll();
$alerts = $pdo->query('SELECT id, alert_type, severity, title, message, created_at FROM system_alerts WHERE status="open" ORDER BY FIELD(severity,"critical","warning","notice","info"), created_at DESC LIMIT 20')->fetchAll();
$suspicious = $pdo->query('SELECT al.id, al.action, al.severity, al.description, al.created_at, u.full_name FROM activity_logs al LEFT JOIN users u ON u.id=al.user_id WHERE COALESCE(al.is_sensitive,0)=1 ORDER BY al.created_at DESC LIMIT 20')->fetchAll();
$backup = $pdo->query('SELECT backup_type, status, backup_at, note FROM backup_status_logs ORDER BY backup_at DESC LIMIT 1')->fetch();
json_response(['status'=>'success','date'=>$date,'sales'=>$salesData,'branches'=>$branch->fetchAll(),'vans'=>$van->fetchAll(),'expenses'=>$expenseData,'estimated_profit'=>['gross_margin'=>(float)$profit->fetchColumn()],'low_stock'=>$lowStock,'production_status'=>$prod,'alerts'=>$alerts,'suspicious_actions'=>$suspicious,'backup_status'=>$backup ?: null]);
