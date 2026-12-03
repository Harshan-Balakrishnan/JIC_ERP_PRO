<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/middleware/auth.php';

require_method('GET');
require_permission($pdo, 'accounting.view');

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$account = trim((string)($_GET['account_code'] ?? ''));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$to)) {
    json_response(['status' => 'error', 'message' => 'Invalid date range. Use YYYY-MM-DD.'], 422);
}

$sql = 'SELECT je.entry_date, je.entry_no, je.reference_type, je.reference_id,
               coa.account_code, coa.account_name, jel.description, jel.debit, jel.credit
        FROM journal_entry_lines jel
        JOIN journal_entries je ON je.id = jel.journal_entry_id AND je.status = "posted"
        JOIN chart_of_accounts coa ON coa.id = jel.account_id
        WHERE je.entry_date BETWEEN ? AND ?';
$params = [$from, $to];
if ($account !== '') {
    $sql .= ' AND coa.account_code = ?';
    $params[] = $account;
}
$sql .= ' ORDER BY coa.account_code, je.entry_date, je.id, jel.line_no';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$running = [];
foreach ($rows as &$row) {
    $code = (string)$row['account_code'];
    $running[$code] = ($running[$code] ?? 0.0) + (float)$row['debit'] - (float)$row['credit'];
    $row['running_balance'] = round($running[$code], 2);
}
unset($row);

json_response(['status' => 'success', 'from' => $from, 'to' => $to, 'rows' => $rows]);
