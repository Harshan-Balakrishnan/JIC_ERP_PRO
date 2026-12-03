<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/middleware/auth.php';

$type = (string)($_GET['type'] ?? 'sales');
$permissionMap = [
    'sales' => 'reports.sales',
    'inventory' => 'inventory.view',
    'accounting' => 'accounting.view',
    'payroll' => 'payroll.view',
    'production' => 'production.view',
    'branch' => 'branches.view',
    'van' => 'vans.view',
];
$user = require_permission($pdo, $permissionMap[$type] ?? 'reports.sales');
require_method('GET');
$format = strtolower((string)($_GET['format'] ?? 'print'));
$from = (string)($_GET['from'] ?? date('Y-m-01'));
$to = (string)($_GET['to'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    json_response(['status'=>'error','message'=>'Invalid date range.'], 422);
}

function run_report(PDO $pdo, string $type, string $from, string $to): array {
    switch ($type) {
        case 'sales':
            $sql = 'SELECT s.invoice_no, s.sale_date, COALESCE(b.branch_name,b.name) branch, u.username cashier, s.subtotal, s.discount_amount, s.total_amount, COALESCE(s.returned_amount,0) returned_amount, (s.total_amount-COALESCE(s.returned_amount,0)) net_amount, s.payment_method, s.payment_status, s.sale_status FROM sales s JOIN branches b ON b.id=s.branch_id JOIN users u ON u.id=s.cashier_id WHERE s.deleted_at IS NULL AND DATE(s.sale_date) BETWEEN ? AND ? ORDER BY s.sale_date DESC';
            $title = 'Sales Report'; break;
        case 'inventory':
            $sql = 'SELECT product_name, barcode, current_stock, reorder_level, cost_price, price, (current_stock*cost_price) inventory_value, status FROM stock WHERE deleted_at IS NULL ORDER BY product_name';
            $title = 'Inventory Report'; break;
        case 'accounting':
            $sql = 'SELECT coa.account_code, coa.account_name, coa.account_type, SUM(jel.debit) debit, SUM(jel.credit) credit, SUM(jel.debit-jel.credit) balance FROM journal_entry_lines jel JOIN journal_entries je ON je.id=jel.journal_entry_id JOIN chart_of_accounts coa ON coa.id=jel.account_id WHERE je.status="posted" AND je.entry_date BETWEEN ? AND ? GROUP BY coa.id ORDER BY coa.account_code';
            $title = 'Accounting Trial Balance'; break;
        case 'payroll':
            $sql = 'SELECT payroll_month, status, total_basic, total_allowance, total_deduction, net_total, accounting_posted, created_at FROM payroll_runs WHERE CONCAT(payroll_month,"-01") BETWEEN ? AND ? ORDER BY payroll_month DESC';
            $title = 'Payroll Report'; break;
        case 'production':
            $sql = 'SELECT batch_no, planned_qty, produced_qty, status, started_at, completed_at, total_cost FROM production_batches WHERE DATE(COALESCE(completed_at,started_at,created_at)) BETWEEN ? AND ? ORDER BY created_at DESC';
            $title = 'Production Report'; break;
        case 'branch':
            $sql = 'SELECT COALESCE(b.branch_code, CONCAT("BR-",b.id)) branch_code, COALESCE(b.branch_name,b.name) branch_name, COALESCE(b.branch_type,b.type) branch_type, COALESCE(SUM(bi.quantity*s.cost_price),0) inventory_value FROM branches b LEFT JOIN branch_inventory bi ON bi.branch_id=b.id LEFT JOIN stock s ON s.id=bi.stock_id WHERE b.deleted_at IS NULL GROUP BY b.id, b.branch_code, b.branch_name, b.name, b.branch_type, b.type ORDER BY branch_name';
            $title = 'Branch Report'; break;
        case 'van':
            $sql = 'SELECT v.van_code, v.van_name, v.driver_name, v.status, COALESCE(SUM(vc.cash_sales+vc.card_sales+vc.online_sales),0) sales_amount, COALESCE(SUM(vc.expenses),0) expense_amount, COALESCE(SUM(vc.handed_over_amount),0) handed_over_amount FROM vans v LEFT JOIN van_collections vc ON vc.van_id=v.id AND vc.business_date BETWEEN ? AND ? WHERE v.deleted_at IS NULL GROUP BY v.id, v.van_code, v.van_name, v.driver_name, v.status ORDER BY v.van_name';
            $title = 'Van Report'; break;
        default:
            throw new RuntimeException('Unsupported report type.');
    }
    $stmt = $pdo->prepare($sql);
    if (strpos($sql, '?') !== false) $stmt->execute([$from, $to]); else $stmt->execute();
    return [$title, $stmt->fetchAll(PDO::FETCH_ASSOC)];
}

try {
    [$title, $rows] = run_report($pdo, $type, $from, $to);
} catch (Throwable $e) {
    json_response(['status'=>'error','message'=>$e->getMessage()], 400);
}

$filename = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $title)) . '_' . $from . '_to_' . $to;
if ($format === 'csv' || $format === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'.csv"');
    $out = fopen('php://output', 'w');
    if ($rows) fputcsv($out, array_keys($rows[0]));
    foreach ($rows as $row) fputcsv($out, $row);
    fclose($out); exit;
}

header('Content-Type: text/html; charset=utf-8');
?><!doctype html><html><head><meta charset="utf-8"><title><?= htmlspecialchars($title) ?></title><style>body{font-family:Arial,sans-serif;margin:24px}h1{font-size:22px}table{border-collapse:collapse;width:100%;font-size:12px}th,td{border:1px solid #ccc;padding:6px;text-align:left}th{background:#eee}@media print{button{display:none}}</style></head><body><button onclick="window.print()">Print / Save as PDF</button><h1><?= htmlspecialchars($title) ?></h1><p><?= htmlspecialchars($from) ?> to <?= htmlspecialchars($to) ?></p><table><?php if ($rows): ?><thead><tr><?php foreach(array_keys($rows[0]) as $h): ?><th><?= htmlspecialchars($h) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach($rows as $row): ?><tr><?php foreach($row as $v): ?><td><?= htmlspecialchars((string)$v) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody><?php else: ?><tr><td>No records</td></tr><?php endif; ?></table></body></html>
