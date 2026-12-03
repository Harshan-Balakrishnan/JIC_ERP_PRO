<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'accounting.view');
require_method('GET');
$asOf=$_GET['as_of']??date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$asOf)) json_response(['status'=>'error','message'=>'Invalid as-of date'],422);
$stmt=$pdo->prepare('SELECT coa.account_type, coa.account_code, coa.account_name,
  CASE WHEN coa.normal_balance="debit" THEN COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jel.debit-jel.credit ELSE 0 END),0) ELSE COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jel.credit-jel.debit ELSE 0 END),0) END balance
FROM chart_of_accounts coa
LEFT JOIN journal_entry_lines jel ON jel.account_id=coa.id
LEFT JOIN journal_entries je ON je.id=jel.journal_entry_id AND je.status="posted" AND je.entry_date<=?
WHERE coa.account_type IN ("asset","liability","equity") AND coa.deleted_at IS NULL
GROUP BY coa.id, coa.account_type, coa.account_code, coa.account_name, coa.normal_balance
ORDER BY coa.account_code');
$stmt->execute([$asOf]); $rows=$stmt->fetchAll();
$assets=0.0;$liabilities=0.0;$equity=0.0;foreach($rows as $r){if($r['account_type']==='asset')$assets+=(float)$r['balance'];elseif($r['account_type']==='liability')$liabilities+=(float)$r['balance'];elseif($r['account_type']==='equity')$equity+=(float)$r['balance'];}
$pl=$pdo->prepare('SELECT COALESCE(SUM(CASE WHEN coa.account_type="income" THEN jel.credit-jel.debit WHEN coa.account_type IN ("expense","cogs") THEN -(jel.debit-jel.credit) ELSE 0 END),0) retained_profit
FROM journal_entry_lines jel JOIN journal_entries je ON je.id=jel.journal_entry_id AND je.status="posted" JOIN chart_of_accounts coa ON coa.id=jel.account_id
WHERE je.entry_date<=? AND coa.account_type IN ("income","expense","cogs") AND coa.deleted_at IS NULL');
$pl->execute([$asOf]); $retainedProfit=(float)$pl->fetchColumn();
$equityWithProfit=$equity+$retainedProfit;
json_response(['status'=>'success','as_of'=>$asOf,'assets'=>round($assets,2),'liabilities'=>round($liabilities,2),'equity'=>round($equity,2),'retained_profit'=>round($retainedProfit,2),'equity_including_profit'=>round($equityWithProfit,2),'balanced'=>round($assets,2)===round($liabilities+$equityWithProfit,2),'rows'=>$rows]);
