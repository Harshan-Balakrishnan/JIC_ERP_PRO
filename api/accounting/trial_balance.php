<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'accounting.view');
require_method('GET');
$from = $_GET['from'] ?? date('Y-m-01'); $to = $_GET['to'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$to) || $from > $to) json_response(['status'=>'error','message'=>'Invalid date range'],422);
$stmt = $pdo->prepare('SELECT coa.account_code, coa.account_name, coa.account_type,
  COALESCE(SUM(CASE WHEN je.status="posted" AND je.entry_date BETWEEN ? AND ? THEN jel.debit ELSE 0 END),0) debit,
  COALESCE(SUM(CASE WHEN je.status="posted" AND je.entry_date BETWEEN ? AND ? THEN jel.credit ELSE 0 END),0) credit,
  COALESCE(SUM(CASE WHEN je.status="posted" AND je.entry_date BETWEEN ? AND ? THEN jel.debit-jel.credit ELSE 0 END),0) balance
FROM chart_of_accounts coa
LEFT JOIN journal_entry_lines jel ON jel.account_id=coa.id
LEFT JOIN journal_entries je ON je.id=jel.journal_entry_id
WHERE coa.deleted_at IS NULL
GROUP BY coa.id, coa.account_code, coa.account_name, coa.account_type
ORDER BY coa.account_code');
$stmt->execute([$from,$to,$from,$to,$from,$to]);
$rows = $stmt->fetchAll();
$totalDebit = array_sum(array_map(fn($r)=>(float)$r['debit'],$rows)); $totalCredit = array_sum(array_map(fn($r)=>(float)$r['credit'],$rows));
json_response(['status'=>'success','from'=>$from,'to'=>$to,'balanced'=>round($totalDebit,2)===round($totalCredit,2),'total_debit'=>round($totalDebit,2),'total_credit'=>round($totalCredit,2),'rows'=>$rows]);
