<?php
declare(strict_types=1);
/**
 * Control & Monitoring Upgrade v1 static checks.
 * Run before staging migration: php tests/control_monitoring_static_tests.php
 */
$root = realpath(__DIR__ . '/..');
$failures = [];
function cm_fail(array &$failures, string $message): void { $failures[] = $message; }
function cm_text(string $rel): string { global $root; return file_exists($root.'/'.$rel) ? (string)file_get_contents($root.'/'.$rel) : ''; }
$requiredFiles = [
 'database/migrations/006_control_monitoring_v1.sql',
 'database/rollback/rollback_006_control_monitoring_v1_safe.sql',
 'app/helpers/alerts.php','app/helpers/control_monitoring.php',
 'public/daily_closing.php','public/shifts.php','public/owner_dashboard.php','public/alerts.php','public/audit_dashboard.php',
 'api/closing/create.php','api/closing/approve.php','api/shifts/open.php','api/shifts/close.php','api/owner/dashboard.php','api/alerts/generate.php','api/customers/consent_update.php','api/customers/export_phones.php','api/audit/list.php'
];
foreach ($requiredFiles as $rel) if (!file_exists($root.'/'.$rel)) cm_fail($failures, 'Missing upgrade file: '.$rel);
$migration = cm_text('database/migrations/006_control_monitoring_v1.sql');
foreach (['daily_closings','cashier_shifts','system_alerts','alert_rules','customer_consent_logs','backup_status_logs','sales ADD COLUMN shift_id','sms_opt_in','customer_loyalty_ledger','balance_after','closing.approve','owner.dashboard','customers.export_phone','audit.view'] as $needle) {
    if (!str_contains($migration, $needle)) cm_fail($failures, 'Migration missing expected component: '.$needle);
}
foreach (['api/closing/create.php','api/closing/approve.php','api/shifts/open.php','api/shifts/close.php','api/alerts/action.php','api/alerts/generate.php','api/customers/consent_update.php','api/customers/export_phones.php'] as $rel) {
    $txt = cm_text($rel);
    foreach (['require_method(\'POST\')','verify_csrf','require_permission'] as $needle) {
        if (!str_contains($txt, $needle)) cm_fail($failures, "$rel missing $needle");
    }
}
if (!str_contains(cm_text('api/pos/create_sale.php'), 'shift_id')) cm_fail($failures, 'POS sale is not linked to shift_id.');
if (!str_contains(cm_text('api/pos/cancel_sale.php'), 'Points reversed for cancelled sale')) cm_fail($failures, 'Sale cancellation loyalty reversal missing.');
if (!str_contains(cm_text('api/pos/return_items.php'), 'Points reversed for returned items')) cm_fail($failures, 'Sale return loyalty reversal missing.');
if (!str_contains(cm_text('api/customers/loyalty_adjust.php'), 'Cashiers cannot manually adjust')) cm_fail($failures, 'Cashier manual loyalty block missing.');
if (!str_contains(cm_text('app/helpers/control_monitoring.php'), 'marketing_opt_in=1') || !str_contains(cm_text('api/customers/export_phones.php'), 'eligible_customer_phone_filter_sql')) cm_fail($failures, 'Customer phone export does not enforce opt-in eligibility.');
if (!str_contains(cm_text('app/helpers/audit.php'), 'is_sensitive')) cm_fail($failures, 'Audit helper does not support sensitive action tagging.');
if ($failures) { echo "FAIL\n".implode("\n", $failures)."\n"; exit(1); }
echo "PASS: Control & Monitoring Upgrade v1 static checks completed.\n";
