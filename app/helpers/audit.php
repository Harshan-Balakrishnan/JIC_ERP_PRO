<?php
declare(strict_types=1);

function infer_audit_module(string $action, ?string $referenceType = null): string {
    $source = strtolower($referenceType ?: $action);
    if (str_contains($source, 'sale') || str_contains($source, 'refund')) return 'sales';
    if (str_contains($source, 'stock') || str_contains($source, 'inventory')) return 'inventory';
    if (str_contains($source, 'closing')) return 'closing';
    if (str_contains($source, 'shift')) return 'shifts';
    if (str_contains($source, 'login') || str_contains($source, 'permission') || str_contains($source, 'user')) return 'security';
    if (str_contains($source, 'expense')) return 'expenses';
    if (str_contains($source, 'payroll')) return 'payroll';
    if (str_contains($source, 'production')) return 'production';
    if (str_contains($source, 'customer') || str_contains($source, 'loyalty') || str_contains($source, 'consent')) return 'customers';
    return 'general';
}

function infer_audit_severity(string $action): string {
    $a = strtolower($action);
    if (str_contains($a, 'failed') || str_contains($a, 'negative') || str_contains($a, 'permission')) return 'critical';
    if (str_contains($a, 'cancel') || str_contains($a, 'refund') || str_contains($a, 'return') || str_contains($a, 'adjust') || str_contains($a, 'approval') || str_contains($a, 'export')) return 'warning';
    if (str_contains($a, 'closing') || str_contains($a, 'shift')) return 'notice';
    return 'info';
}

function is_sensitive_audit_action(string $action): int {
    $a = strtolower($action);
    foreach (['cancel','refund','return','adjust','approval','login_failed','permission','export','closing','shift','password'] as $needle) {
        if (str_contains($a, $needle)) return 1;
    }
    return 0;
}

function log_activity(PDO $pdo, ?int $user_id, string $action, string $description = '', ?string $referenceType = null, ?int $referenceId = null, ?string $module = null, ?string $severity = null, ?bool $isSensitive = null): void {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $agent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
        $module = $module ?: infer_audit_module($action, $referenceType);
        $severity = $severity ?: infer_audit_severity($action);
        $isSensitiveInt = $isSensitive === null ? is_sensitive_audit_action($action) : ($isSensitive ? 1 : 0);

        $cols = $pdo->query('SHOW COLUMNS FROM activity_logs')->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('module', $cols, true) && in_array('severity', $cols, true) && in_array('is_sensitive', $cols, true)) {
            $stmt = $pdo->prepare('INSERT INTO activity_logs (user_id, action, module, severity, is_sensitive, description, ip_address, user_agent, reference_type, reference_id) VALUES (?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$user_id, $action, $module, $severity, $isSensitiveInt, $description, $ip, $agent, $referenceType, $referenceId]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO activity_logs (user_id, action, description, ip_address, user_agent, reference_type, reference_id) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([$user_id, $action, $description, $ip, $agent, $referenceType, $referenceId]);
        }
    } catch (Throwable $e) {
        error_log('ERP audit log failed: ' . $e->getMessage());
    }
}
