<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'accounting.view');
require_method('GET');
$from=$_GET['from']??date('Y-m-01'); $to=$_GET['to']??date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$to) || $from > $to) json_response(['status'=>'error','message'=>'Invalid date range'],422);
$stmt=$pdo->prepare('SELECT coa.account_type, coa.account_code, coa.account_name,
  CASE WHEN coa.account_type="income" THEN SUM(jel.credit-jel.debit) ELSE SUM(jel.debit-jel.credit) END amount
FROM journal_entry_lines jel
JOIN journal_entries je ON je.id=jel.journal_entry_id AND je.status="posted"
JOIN chart_of_accounts coa ON coa.id=jel.account_id
WHERE je.entry_date BETWEEN ? AND ? AND coa.account_type IN ("income","expense","cogs") AND coa.deleted_at IS NULL
GROUP BY coa.id, coa.account_type, coa.account_code, coa.account_name
ORDER BY coa.account_code');
$stmt->execute([$from,$to]); $rows=$stmt->fetchAll();
$income=0.0;$expenses=0.0;$cogs=0.0;
foreach($rows as $r){$amt=(float)$r['amount']; if($r['account_type']==='income')$income+=$amt;elseif($r['account_type']==='cogs')$cogs+=$amt;else$expenses+=$amt;}
json_response(['status'=>'success','from'=>$from,'to'=>$to,'income'=>round($income,2),'cogs'=>round($cogs,2),'gross_profit'=>round($income-$cogs,2),'expenses'=>round($expenses,2),'net_profit'=>round($income-$cogs-$expenses,2),'rows'=>$rows]);
