<?php
declare(strict_types=1);
/**
 * JANUSHAN ERP PRO production smoke tests.
 * Run after applying migrations on staging: php tests/production_smoke_tests.php
 * This script performs non-destructive schema, accounting and inventory integrity checks.
 */
require_once __DIR__ . '/../app/config/db.php';

$failures = [];
function fail_check(array &$failures, string $message): void { $failures[] = $message; }
function table_exists(PDO $pdo, string $table): bool {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}
function column_exists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $stmt->execute([$table,$column]);
    return (int)$stmt->fetchColumn() > 0;
}

$requiredTables = [
    'users','roles','permissions','role_permissions','activity_logs','login_attempts',
    'branches','categories','stock','sales','sale_items','stock_movements','customers','customer_loyalty_ledger',
    'suppliers','purchase_orders','purchase_order_items','supplier_payments','employees','attendance','payroll_runs','payroll_items',
    'raw_materials','raw_material_movements','recipes','recipe_items','production_batches','production_material_usage',
    'expenses','cash_accounts','finance_transactions','branch_inventory','vans','van_inventory','van_collections',
    'inventory_reconciliations','inventory_reconciliation_items','chart_of_accounts','journal_entries','journal_entry_lines',
    'daily_closings','cashier_shifts','system_alerts','alert_rules','customer_consent_logs','backup_status_logs'
];
foreach ($requiredTables as $table) if (!table_exists($pdo, $table)) fail_check($failures, "Missing table: {$table}");

$requiredColumns = [
    ['branches','branch_code'],['branches','branch_name'],['branches','branch_type'],
    ['customers','customer_code'],['customers','total_spent'],['customers','visit_count'],['customers','last_purchase_at'],['customers','sms_opt_in'],['customers','whatsapp_opt_in'],['customers','marketing_opt_in'],['customers','consent_source'],['customers','opt_out_at'],
    ['stock','cost_price'],['stock','barcode'],['stock','branch_id'],
    ['sales','shift_id'],['sales','returned_amount'],['sales','cancelled_by'],['sales','cancelled_at'],['sales','cancellation_reason'],
    ['sale_items','returned_qty'],
    ['stock_movements','location_type'],['stock_movements','location_id'],['stock_movements','source_location_type'],['stock_movements','destination_location_type'],
    ['inventory_reconciliations','reconciliation_no'],['inventory_reconciliation_items','reason'],
    ['payroll_runs','accounting_posted'],['payroll_runs','accounting_posted_at'],['payroll_runs','paid_by'],['payroll_runs','paid_at'],
    ['journal_entries','total_debit'],['journal_entries','total_credit'],['journal_entries','posted_at'],['journal_entry_lines','debit'],['journal_entry_lines','credit'],
    ['customer_loyalty_ledger','balance_after'],['customer_loyalty_ledger','reference_type'],['customer_loyalty_ledger','approval_status'],
    ['daily_closings','variance'],['daily_closings','status'],['cashier_shifts','variance'],['cashier_shifts','status'],['system_alerts','severity'],['system_alerts','status'],['activity_logs','severity'],['activity_logs','module'],['activity_logs','is_sensitive'],
    ['van_inventory','business_date']
];
foreach ($requiredColumns as [$table,$column]) if (!column_exists($pdo, $table, $column)) fail_check($failures, "Missing column: {$table}.{$column}");

if (table_exists($pdo, 'chart_of_accounts')) {
    $codes = ['1000','1200','1300','1310','2000','2110','2120','3000','4000','5000','6000','6300'];
    $in = implode(',', array_fill(0, count($codes), '?'));
    $stmt = $pdo->prepare("SELECT account_code FROM chart_of_accounts WHERE account_code IN ($in) AND deleted_at IS NULL");
    $stmt->execute($codes);
    $present = array_column($stmt->fetchAll(), 'account_code');
    foreach ($codes as $code) if (!in_array($code, $present, true)) fail_check($failures, "Missing chart of accounts code: {$code}");
}

if (table_exists($pdo, 'journal_entries') && table_exists($pdo, 'journal_entry_lines')) {
    $stmt = $pdo->query('SELECT entry_no FROM journal_entries WHERE status="posted" AND ROUND(total_debit,2) <> ROUND(total_credit,2) LIMIT 10');
    foreach ($stmt->fetchAll() as $row) fail_check($failures, 'Unbalanced posted journal header: ' . $row['entry_no']);

    $stmt = $pdo->query('SELECT je.entry_no, ROUND(COALESCE(SUM(jel.debit),0),2) debits, ROUND(COALESCE(SUM(jel.credit),0),2) credits FROM journal_entries je JOIN journal_entry_lines jel ON jel.journal_entry_id=je.id WHERE je.status="posted" GROUP BY je.id HAVING debits <> credits LIMIT 10');
    foreach ($stmt->fetchAll() as $row) fail_check($failures, 'Unbalanced posted journal lines: ' . $row['entry_no']);

    $stmt = $pdo->query('SELECT ROUND(COALESCE(SUM(jel.debit),0),2) debits, ROUND(COALESCE(SUM(jel.credit),0),2) credits FROM journal_entry_lines jel JOIN journal_entries je ON je.id=jel.journal_entry_id WHERE je.status="posted"');
    $row = $stmt->fetch();
    if ($row && (float)$row['debits'] !== (float)$row['credits']) fail_check($failures, 'Trial balance line totals do not match.');
}

$nonNegativeChecks = [
    ['stock','current_stock'],['stock','sold_qty'],['stock','damaged_qty'],['stock','expired_qty'],
    ['branch_inventory','quantity'],['van_inventory','quantity'],['raw_materials','current_stock']
];
foreach ($nonNegativeChecks as [$table,$column]) {
    if (table_exists($pdo, $table) && column_exists($pdo, $table, $column)) {
        $stmt = $pdo->query("SELECT COUNT(*) FROM {$table} WHERE {$column} < 0");
        if ((int)$stmt->fetchColumn() > 0) fail_check($failures, "Negative values found in {$table}.{$column}");
    }
}

if (table_exists($pdo, 'sale_items') && column_exists($pdo, 'sale_items', 'returned_qty')) {
    $stmt = $pdo->query('SELECT COUNT(*) FROM sale_items WHERE returned_qty < 0 OR returned_qty > qty');
    if ((int)$stmt->fetchColumn() > 0) fail_check($failures, 'Invalid returned_qty detected in sale_items.');
}

if (table_exists($pdo, 'stock_movements') && column_exists($pdo, 'stock_movements', 'source_location_type')) {
    $stmt = $pdo->query("SELECT COUNT(*) FROM stock_movements WHERE movement_type IN ('transfer_out','transfer_in') AND (source_location_type IS NULL OR destination_location_type IS NULL)");
    if ((int)$stmt->fetchColumn() > 0) fail_check($failures, 'Transfer stock movements missing source/destination traceability.');
}


if (table_exists($pdo, 'daily_closings')) {
    $stmt = $pdo->query('SELECT branch_id, closing_date, COUNT(*) c FROM daily_closings GROUP BY branch_id, closing_date HAVING c > 1 LIMIT 1');
    if ($stmt->fetch()) fail_check($failures, 'Duplicate daily closing branch/date detected.');
    $stmt = $pdo->query('SELECT COUNT(*) FROM daily_closings WHERE status="approved" AND approved_by IS NULL');
    if ((int)$stmt->fetchColumn() > 0) fail_check($failures, 'Approved daily closings without approver detected.');
}
if (table_exists($pdo, 'cashier_shifts')) {
    $stmt = $pdo->query('SELECT cashier_id, COUNT(*) c FROM cashier_shifts WHERE status="open" GROUP BY cashier_id HAVING c > 1 LIMIT 1');
    if ($stmt->fetch()) fail_check($failures, 'Cashier has more than one open shift.');
}
if (table_exists($pdo, 'customers') && column_exists($pdo, 'customers','marketing_opt_in')) {
    $stmt = $pdo->query('SELECT COUNT(*) FROM customers WHERE opt_out_at IS NOT NULL AND (sms_opt_in=1 OR whatsapp_opt_in=1 OR marketing_opt_in=1)');
    if ((int)$stmt->fetchColumn() > 0) fail_check($failures, 'Opted-out customers still marked as opted-in.');
}
if (table_exists($pdo, 'customer_loyalty_ledger') && column_exists($pdo, 'customer_loyalty_ledger','balance_after')) {
    $stmt = $pdo->query('SELECT COUNT(*) FROM customer_loyalty_ledger WHERE balance_after < 0');
    if ((int)$stmt->fetchColumn() > 0) fail_check($failures, 'Negative loyalty balance detected.');
}

if (table_exists($pdo, 'vans')) {
    $stmt = $pdo->query("SELECT COUNT(*) FROM branches WHERE branch_type='franchise'");
    if ((int)$stmt->fetchColumn() > 0) fail_check($failures, 'Out-of-scope franchise branch type still exists in data.');
}

if ($failures) {
    echo "FAIL\n" . implode("\n", $failures) . "\n";
    exit(1);
}
echo "PASS: production smoke checks completed.\n";
