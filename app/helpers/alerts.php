<?php
declare(strict_types=1);

function alert_table_exists(PDO $pdo, string $table): bool {
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $stmt->execute([$table]);
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        error_log('Alert table check failed: ' . $e->getMessage());
        return false;
    }
}

function create_system_alert(PDO $pdo, string $type, string $severity, string $title, string $message, ?int $branchId = null, ?string $relatedTable = null, ?int $relatedId = null, ?int $createdBy = null): void {
    if (!alert_table_exists($pdo, 'system_alerts')) return;
    $allowedSeverity = ['info','notice','warning','critical'];
    if (!in_array($severity, $allowedSeverity, true)) $severity = 'notice';
    try {
        $open = $pdo->prepare('SELECT id FROM system_alerts WHERE alert_type=? AND COALESCE(branch_id,0)=COALESCE(?,0) AND COALESCE(related_table,"")=COALESCE(?,"") AND COALESCE(related_id,0)=COALESCE(?,0) AND status="open" LIMIT 1');
        $open->execute([$type, $branchId, $relatedTable, $relatedId]);
        if ($open->fetchColumn()) return;
        $stmt = $pdo->prepare('INSERT INTO system_alerts (alert_type, severity, title, message, branch_id, related_table, related_id, created_by) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->execute([substr($type,0,60), $severity, substr($title,0,160), substr($message,0,500), $branchId, $relatedTable, $relatedId, $createdBy]);
    } catch (Throwable $e) {
        error_log('Create alert failed: ' . $e->getMessage());
    }
}

function rule_threshold(PDO $pdo, string $ruleCode, ?float $defaultAmount = null, ?int $defaultQty = null): array {
    if (!alert_table_exists($pdo, 'alert_rules')) return ['enabled' => true, 'amount' => $defaultAmount, 'qty' => $defaultQty, 'severity' => 'warning'];
    try {
        $stmt = $pdo->prepare('SELECT * FROM alert_rules WHERE rule_code=? LIMIT 1');
        $stmt->execute([$ruleCode]);
        $row = $stmt->fetch();
        if (!$row) return ['enabled' => true, 'amount' => $defaultAmount, 'qty' => $defaultQty, 'severity' => 'warning'];
        return ['enabled' => (int)$row['is_enabled'] === 1, 'amount' => $row['threshold_amount'] !== null ? (float)$row['threshold_amount'] : $defaultAmount, 'qty' => $row['threshold_qty'] !== null ? (int)$row['threshold_qty'] : $defaultQty, 'severity' => (string)$row['severity']];
    } catch (Throwable $e) {
        return ['enabled' => true, 'amount' => $defaultAmount, 'qty' => $defaultQty, 'severity' => 'warning'];
    }
}

function alert_large_expense_if_needed(PDO $pdo, int $expenseId, int $branchId, float $amount, string $title, int $userId): void {
    $rule = rule_threshold($pdo, 'LARGE_EXPENSE', 5000.0, null);
    if ($rule['enabled'] && $amount >= (float)$rule['amount']) {
        create_system_alert($pdo, 'large_expense', $rule['severity'], 'Large expense recorded', 'Expense Rs. '.number_format($amount,2).' recorded: '.$title, $branchId, 'expenses', $expenseId, $userId);
    }
}

function alert_cash_variance_if_needed(PDO $pdo, string $scope, int $recordId, ?int $branchId, float $variance, int $userId): void {
    $rule = rule_threshold($pdo, 'CASH_SHORTAGE', 100.0, null);
    if (!$rule['enabled']) return;
    if (abs($variance) >= (float)$rule['amount']) {
        $title = $variance < 0 ? 'Cash shortage detected' : 'Cash excess detected';
        create_system_alert($pdo, 'cash_variance', $rule['severity'], $title, ucfirst($scope).' variance Rs. '.number_format($variance,2), $branchId, $scope, $recordId, $userId);
    }
}

function generate_low_stock_alerts(PDO $pdo, ?int $createdBy = null): int {
    if (!alert_table_exists($pdo, 'system_alerts')) return 0;
    $count = 0;
    try {
        $stmt = $pdo->query('SELECT id, product_name, current_stock, reorder_level FROM stock WHERE deleted_at IS NULL AND status="active" AND current_stock <= reorder_level ORDER BY current_stock ASC LIMIT 100');
        foreach ($stmt->fetchAll() as $row) {
            create_system_alert($pdo, 'low_stock', 'warning', 'Low stock: '.$row['product_name'], 'Current stock '.$row['current_stock'].' is at/below reorder level '.$row['reorder_level'], null, 'stock', (int)$row['id'], $createdBy);
            $count++;
        }
    } catch (Throwable $e) {
        error_log('Low stock alert generation failed: ' . $e->getMessage());
    }
    return $count;
}

function generate_backup_alert_if_needed(PDO $pdo, ?int $createdBy = null): void {
    if (!alert_table_exists($pdo, 'backup_status_logs')) return;
    try {
        $stmt = $pdo->query('SELECT MAX(backup_at) FROM backup_status_logs WHERE status="success"');
        $last = $stmt->fetchColumn();
        if (!$last || strtotime((string)$last) < (time() - 86400)) {
            create_system_alert($pdo, 'backup_not_completed', 'critical', 'Backup not completed', 'No successful backup status has been recorded in the last 24 hours.', null, 'backup_status_logs', null, $createdBy);
        }
    } catch (Throwable $e) {
        error_log('Backup alert generation failed: ' . $e->getMessage());
    }
}
