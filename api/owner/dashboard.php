<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_method('GET');
$user = require_permission($pdo, 'owner.dashboard');
$date = $_GET['date'] ?? date('Y-m-d');
$parsed = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Colombo')) : false;
if (!$parsed || $parsed->format('Y-m-d') !== $date) json_response(['status'=>'error','message'=>'Choose a valid business date.'],422);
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

// Advisory owner-only request ledger checks. A mismatch is a reconciliation issue, not proof of fraud.
$requestHealth = ['state'=>'unavailable'];
try {
    $req = $pdo->prepare('SELECT COUNT(*) total_requests,
      COALESCE(SUM(CASE WHEN r.result_json IS NULL OR r.completed_at IS NULL OR r.sale_id IS NULL THEN 1 ELSE 0 END),0) incomplete,
      COALESCE(SUM(CASE WHEN r.sale_id IS NOT NULL AND s.id IS NULL THEN 1 ELSE 0 END),0) missing_sales
      FROM pos_sale_requests r LEFT JOIN sales s ON s.id=r.sale_id WHERE r.created_at >= ? AND r.created_at < DATE_ADD(?, INTERVAL 1 DAY)');
    $req->execute([$date,$date]);
    $health=$req->fetch() ?: [];
    $duplicates=$pdo->prepare('SELECT COUNT(*) FROM (SELECT sale_id FROM pos_sale_requests WHERE sale_id IS NOT NULL GROUP BY sale_id HAVING COUNT(*) > 1) duplicates_found');
    $duplicates->execute();
    $requestHealth=['state'=>'available','total_requests'=>(int)($health['total_requests']??0),'incomplete'=>(int)($health['incomplete']??0),
      'missing_sales'=>(int)($health['missing_sales']??0),'duplicate_sale_links'=>(int)$duplicates->fetchColumn()];
} catch (Throwable $e) {
    error_log('Owner request ledger check unavailable.');
}
json_response(['status'=>'success','date'=>$date,'generated_at'=>gmdate('Y-m-d\TH:i:s\Z'),'request_health'=>$requestHealth,'sales'=>$salesData,'branches'=>$branch->fetchAll(),'vans'=>$van->fetchAll(),'expenses'=>$expenseData,'estimated_profit'=>['gross_margin'=>(float)$profit->fetchColumn()],'low_stock'=>$lowStock,'production_status'=>$prod,'alerts'=>$alerts,'suspicious_actions'=>$suspicious,'backup_status'=>$backup ?: null]);
