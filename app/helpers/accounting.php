<?php
declare(strict_types=1);

function accounting_table_exists(PDO $pdo, string $table): bool {
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $stmt->execute([$table]);
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        error_log('Accounting table check failed: ' . $e->getMessage());
        return false;
    }
}

function account_id(PDO $pdo, string $code): int {
    $stmt = $pdo->prepare('SELECT id FROM chart_of_accounts WHERE account_code=? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$code]);
    $id = (int)$stmt->fetchColumn();
    if ($id <= 0) throw new RuntimeException('Accounting account not configured: ' . $code);
    return $id;
}

function create_journal_entry(PDO $pdo, string $entryDate, string $referenceType, int $referenceId, string $description, array $lines, ?int $branchId, ?int $createdBy): int {
    if (!accounting_table_exists($pdo, 'journal_entries')) return 0;
    $debit = 0.0; $credit = 0.0; $clean = [];
    foreach ($lines as $line) {
        $d = round((float)($line['debit'] ?? 0), 2);
        $c = round((float)($line['credit'] ?? 0), 2);
        if ($d < 0 || $c < 0 || ($d > 0 && $c > 0)) throw new RuntimeException('Invalid journal line.');
        if ($d == 0.0 && $c == 0.0) continue;
        $debit += $d; $credit += $c;
        $line['debit'] = $d; $line['credit'] = $c; $clean[] = $line;
    }
    if (round($debit, 2) !== round($credit, 2) || $debit <= 0 || count($clean) < 2) throw new RuntimeException('Journal entry is not balanced.');
    $entryNo = 'JE-' . date('Ymd-His') . '-' . random_int(1000, 9999);
    $stmt = $pdo->prepare('INSERT INTO journal_entries (entry_no, entry_date, branch_id, reference_type, reference_id, description, status, total_debit, total_credit, created_by, posted_by, posted_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())');
    $stmt->execute([$entryNo, $entryDate, $branchId, $referenceType, $referenceId, substr($description,0,255), 'posted', $debit, $credit, $createdBy, $createdBy]);
    $entryId = (int)$pdo->lastInsertId();
    $lineStmt = $pdo->prepare('INSERT INTO journal_entry_lines (journal_entry_id, account_id, line_no, description, debit, credit) VALUES (?,?,?,?,?,?)');
    $i = 1;
    foreach ($clean as $line) {
        $lineStmt->execute([$entryId, (int)$line['account_id'], $i++, substr((string)($line['description'] ?? $description),0,255), $line['debit'], $line['credit']]);
    }
    return $entryId;
}

function payment_allocation(float $total, float $paid, string $paymentMethod): array {
    $total = max(0.0, round($total, 2));
    $paid = max(0.0, round($paid, 2));
    if ($paymentMethod === 'credit') return ['cash' => 0.0, 'receivable' => $total];
    $cash = min($paid, $total);
    $receivable = max(0.0, $total - $cash);
    return ['cash' => $cash, 'receivable' => $receivable];
}

function post_sale_accounting(PDO $pdo, int $saleId, int $branchId, float $total, float $paid, float $cogs, string $paymentMethod, int $createdBy): void {
    if (!accounting_table_exists($pdo, 'journal_entries')) return;
    $alloc = payment_allocation($total, $paid, $paymentMethod);
    $lines = [];
    if ($alloc['cash'] > 0) $lines[] = ['account_id' => account_id($pdo, '1000'), 'debit' => $alloc['cash'], 'credit' => 0, 'description' => 'POS sale cash/card/online collection'];
    if ($alloc['receivable'] > 0) $lines[] = ['account_id' => account_id($pdo, '1200'), 'debit' => $alloc['receivable'], 'credit' => 0, 'description' => 'POS sale customer receivable'];
    $lines[] = ['account_id' => account_id($pdo, '4000'), 'debit' => 0, 'credit' => $total, 'description' => 'POS sales revenue'];
    if ($cogs > 0) {
        $lines[] = ['account_id' => account_id($pdo, '5000'), 'debit' => $cogs, 'credit' => 0, 'description' => 'Cost of goods sold'];
        $lines[] = ['account_id' => account_id($pdo, '1300'), 'debit' => 0, 'credit' => $cogs, 'description' => 'Finished goods inventory reduction'];
    }
    create_journal_entry($pdo, date('Y-m-d'), 'sale', $saleId, 'POS sale accounting posting', $lines, $branchId, $createdBy);
}

function post_purchase_receipt_accounting(PDO $pdo, int $poId, int $branchId, float $inventoryValue, int $createdBy, float $paidAmount = 0.0): void {
    if (!accounting_table_exists($pdo, 'journal_entries') || $inventoryValue <= 0) return;
    $inventoryValue = round($inventoryValue, 2);
    $paidAmount = min(max(round($paidAmount, 2), 0.0), $inventoryValue);
    $payableAmount = round($inventoryValue - $paidAmount, 2);
    $lines = [
        ['account_id' => account_id($pdo, '1300'), 'debit' => $inventoryValue, 'credit' => 0, 'description' => 'Finished goods inventory received'],
    ];
    if ($paidAmount > 0) $lines[] = ['account_id' => account_id($pdo, '1000'), 'debit' => 0, 'credit' => $paidAmount, 'description' => 'Supplier paid from cash/bank'];
    if ($payableAmount > 0) $lines[] = ['account_id' => account_id($pdo, '2000'), 'debit' => 0, 'credit' => $payableAmount, 'description' => 'Supplier payable'];
    create_journal_entry($pdo, date('Y-m-d'), 'purchase_order', $poId, 'Purchase receipt inventory/payment/AP posting', $lines, $branchId, $createdBy);
}

function post_expense_accounting(PDO $pdo, int $expenseId, int $branchId, float $amount, string $title, int $createdBy, string $paymentMethod = 'cash'): void {
    if (!accounting_table_exists($pdo, 'journal_entries') || $amount <= 0) return;
    $creditAccount = strtolower($paymentMethod) === 'credit' ? '2000' : '1000';
    $creditDescription = strtolower($paymentMethod) === 'credit' ? 'Expense payable' : 'Cash/bank payment';
    create_journal_entry($pdo, date('Y-m-d'), 'expense', $expenseId, $title, [
        ['account_id' => account_id($pdo, '6000'), 'debit' => $amount, 'credit' => 0, 'description' => $title],
        ['account_id' => account_id($pdo, $creditAccount), 'debit' => 0, 'credit' => $amount, 'description' => $creditDescription],
    ], $branchId, $createdBy);
}

function post_production_accounting(PDO $pdo, int $batchId, ?int $branchId, float $materialCost, float $labourCost, float $overheadCost, int $createdBy): void {
    if (!accounting_table_exists($pdo, 'journal_entries')) return;
    $total = round($materialCost + $labourCost + $overheadCost, 2);
    if ($total <= 0) return;
    $lines = [
        ['account_id' => account_id($pdo, '1300'), 'debit' => $total, 'credit' => 0, 'description' => 'Finished goods produced'],
    ];
    if ($materialCost > 0) $lines[] = ['account_id' => account_id($pdo, '1310'), 'debit' => 0, 'credit' => $materialCost, 'description' => 'Raw materials consumed'];
    if ($labourCost > 0) $lines[] = ['account_id' => account_id($pdo, '2110'), 'debit' => 0, 'credit' => $labourCost, 'description' => 'Production labour payable/accrual'];
    if ($overheadCost > 0) $lines[] = ['account_id' => account_id($pdo, '2120'), 'debit' => 0, 'credit' => $overheadCost, 'description' => 'Production overhead payable/accrual'];
    create_journal_entry($pdo, date('Y-m-d'), 'production_batch', $batchId, 'Production completion posting', $lines, $branchId, $createdBy);
}

function post_payroll_accounting(PDO $pdo, int $payrollRunId, ?int $branchId, float $netTotal, int $createdBy): void {
    if (!accounting_table_exists($pdo, 'journal_entries') || $netTotal <= 0) return;
    create_journal_entry($pdo, date('Y-m-d'), 'payroll_run', $payrollRunId, 'Payroll payment posting', [
        ['account_id' => account_id($pdo, '6300'), 'debit' => $netTotal, 'credit' => 0, 'description' => 'Payroll salary expense'],
        ['account_id' => account_id($pdo, '1000'), 'debit' => 0, 'credit' => $netTotal, 'description' => 'Payroll paid from cash/bank'],
    ], $branchId, $createdBy);
}

function post_sale_reversal_accounting(PDO $pdo, int $saleId, int $branchId, float $total, float $cogs, int $createdBy, float $paidAmount = 0.0, string $paymentMethod = 'cash'): void {
    if (!accounting_table_exists($pdo, 'journal_entries')) return;
    $alloc = payment_allocation($total, $paidAmount > 0 ? $paidAmount : $total, $paymentMethod);
    $lines = [
        ['account_id' => account_id($pdo, '4000'), 'debit' => $total, 'credit' => 0, 'description' => 'Reverse sales revenue'],
    ];
    if ($alloc['cash'] > 0) $lines[] = ['account_id' => account_id($pdo, '1000'), 'debit' => 0, 'credit' => $alloc['cash'], 'description' => 'Cash refund/reversal'];
    if ($alloc['receivable'] > 0) $lines[] = ['account_id' => account_id($pdo, '1200'), 'debit' => 0, 'credit' => $alloc['receivable'], 'description' => 'Receivable reversal'];
    if ($cogs > 0) {
        $lines[] = ['account_id' => account_id($pdo, '1300'), 'debit' => $cogs, 'credit' => 0, 'description' => 'Inventory restored'];
        $lines[] = ['account_id' => account_id($pdo, '5000'), 'debit' => 0, 'credit' => $cogs, 'description' => 'Reverse COGS'];
    }
    create_journal_entry($pdo, date('Y-m-d'), 'sale_reversal', $saleId, 'Sale cancellation/refund accounting posting', $lines, $branchId, $createdBy);
}

function post_van_collection_accounting(PDO $pdo, int $collectionId, int $branchId, float $sales, float $expenses, float $handedOver, int $createdBy): void {
    if (!accounting_table_exists($pdo, 'journal_entries')) return;
    $lines = [];
    if ($sales > 0) {
        $lines[] = ['account_id' => account_id($pdo, '1000'), 'debit' => $sales, 'credit' => 0, 'description' => 'Van sales collection'];
        $lines[] = ['account_id' => account_id($pdo, '4000'), 'debit' => 0, 'credit' => $sales, 'description' => 'Van sales revenue'];
    }
    if ($expenses > 0) {
        $lines[] = ['account_id' => account_id($pdo, '6000'), 'debit' => $expenses, 'credit' => 0, 'description' => 'Van route expenses'];
        $lines[] = ['account_id' => account_id($pdo, '1000'), 'debit' => 0, 'credit' => $expenses, 'description' => 'Van cash expense'];
    }
    if ($lines) create_journal_entry($pdo, date('Y-m-d'), 'van_collection', $collectionId, 'Van daily collection posting', $lines, $branchId > 0 ? $branchId : null, $createdBy);
}
