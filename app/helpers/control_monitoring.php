<?php
declare(strict_types=1);

function cm_date(string $date): string {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d');
}

function cm_money(float $value): float {
    return round($value, 2);
}

function cm_user_can_manage_all_shifts(array $user): bool {
    return in_array($user['role_name'] ?? '', ['Super Admin','Owner','Manager','Accountant'], true);
}

function active_shift_for_user(PDO $pdo, int $userId, ?int $branchId = null): ?array {
    $sql = 'SELECT * FROM cashier_shifts WHERE cashier_id=? AND status="open"';
    $params = [$userId];
    if ($branchId !== null && $branchId > 0) { $sql .= ' AND branch_id=?'; $params[] = $branchId; }
    $sql .= ' ORDER BY opened_at DESC LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}

function shift_totals(PDO $pdo, int $shiftId, int $cashierId, int $branchId, string $openedAt, ?string $closedAt = null): array {
    $end = $closedAt ?: date('Y-m-d H:i:s');
    $stmt = $pdo->prepare('SELECT
        COALESCE(SUM(CASE WHEN payment_method="cash" AND sale_status<>"cancelled" THEN GREATEST(total_amount-COALESCE(returned_amount,0),0) ELSE 0 END),0) cash_sales,
        COALESCE(SUM(CASE WHEN payment_method="card" AND sale_status<>"cancelled" THEN GREATEST(total_amount-COALESCE(returned_amount,0),0) ELSE 0 END),0) card_sales,
        COALESCE(SUM(CASE WHEN payment_method="online" AND sale_status<>"cancelled" THEN GREATEST(total_amount-COALESCE(returned_amount,0),0) ELSE 0 END),0) online_sales,
        COALESCE(SUM(COALESCE(returned_amount,0)),0) refunds_paid
      FROM sales WHERE branch_id=? AND cashier_id=? AND (shift_id=? OR (shift_id IS NULL AND sale_date BETWEEN ? AND ?)) AND deleted_at IS NULL');
    $stmt->execute([$branchId, $cashierId, $shiftId, $openedAt, $end]);
    $sales = $stmt->fetch() ?: [];
    $exp = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE branch_id=? AND created_by=? AND created_at BETWEEN ? AND ? AND deleted_at IS NULL');
    $exp->execute([$branchId, $cashierId, $openedAt, $end]);
    return [
        'cash_sales' => cm_money((float)($sales['cash_sales'] ?? 0)),
        'card_sales' => cm_money((float)($sales['card_sales'] ?? 0)),
        'online_sales' => cm_money((float)($sales['online_sales'] ?? 0)),
        'refunds_paid' => cm_money((float)($sales['refunds_paid'] ?? 0)),
        'expenses_paid' => cm_money((float)$exp->fetchColumn()),
    ];
}

function daily_closing_totals(PDO $pdo, int $branchId, string $date): array {
    $date = cm_date($date);
    $stmt = $pdo->prepare('SELECT
        COALESCE(SUM(CASE WHEN payment_method="cash" AND sale_status<>"cancelled" THEN GREATEST(total_amount-COALESCE(returned_amount,0),0) ELSE 0 END),0) cash_sales,
        COALESCE(SUM(CASE WHEN payment_method="card" AND sale_status<>"cancelled" THEN GREATEST(total_amount-COALESCE(returned_amount,0),0) ELSE 0 END),0) card_sales,
        COALESCE(SUM(CASE WHEN payment_method="online" AND sale_status<>"cancelled" THEN GREATEST(total_amount-COALESCE(returned_amount,0),0) ELSE 0 END),0) online_sales,
        COALESCE(SUM(CASE WHEN sale_status="cancelled" THEN paid_amount ELSE COALESCE(returned_amount,0) END),0) refunds_paid,
        COUNT(*) invoice_count
      FROM sales WHERE branch_id=? AND DATE(sale_date)=? AND deleted_at IS NULL');
    $stmt->execute([$branchId, $date]);
    $sales = $stmt->fetch() ?: [];
    $exp = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE branch_id=? AND expense_date=? AND deleted_at IS NULL');
    $exp->execute([$branchId, $date]);
    return [
        'cash_sales' => cm_money((float)($sales['cash_sales'] ?? 0)),
        'card_sales' => cm_money((float)($sales['card_sales'] ?? 0)),
        'online_sales' => cm_money((float)($sales['online_sales'] ?? 0)),
        'refunds_paid' => cm_money((float)($sales['refunds_paid'] ?? 0)),
        'expenses_paid' => cm_money((float)$exp->fetchColumn()),
        'invoice_count' => (int)($sales['invoice_count'] ?? 0),
    ];
}

function expected_cash(float $openingCash, float $cashSales, float $expensesPaid, float $refundsPaid): float {
    return cm_money($openingCash + $cashSales - $expensesPaid - $refundsPaid);
}

function add_loyalty_points(PDO $pdo, int $customerId, int $points, string $ledgerType, ?int $saleId, string $referenceType, int $referenceId, string $note, int $createdBy, string $approvalStatus = 'not_required'): int {
    if ($points === 0) return 0;
    $stmt = $pdo->prepare('SELECT loyalty_points FROM customers WHERE id=? AND deleted_at IS NULL FOR UPDATE');
    $stmt->execute([$customerId]);
    $current = $stmt->fetchColumn();
    if ($current === false) throw new RuntimeException('Customer not found.');
    $newBalance = max(0, (int)$current + $points);
    $actualChange = $newBalance - (int)$current;
    if ($actualChange === 0) return $newBalance;
    $pdo->prepare('UPDATE customers SET loyalty_points=? WHERE id=?')->execute([$newBalance, $customerId]);
    $insert = $pdo->prepare('INSERT INTO customer_loyalty_ledger (customer_id, sale_id, reference_type, reference_id, points_change, balance_after, ledger_type, approval_status, note, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $insert->execute([$customerId, $saleId, $referenceType, $referenceId, $actualChange, $newBalance, $ledgerType, $approvalStatus, substr($note,0,255), $createdBy]);
    return $newBalance;
}

function eligible_customer_phone_filter_sql(): string {
    return 'deleted_at IS NULL AND status="active" AND phone IS NOT NULL AND phone<>"" AND marketing_opt_in=1 AND opt_out_at IS NULL';
}
