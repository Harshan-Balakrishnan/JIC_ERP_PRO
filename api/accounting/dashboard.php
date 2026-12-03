<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_permission($pdo, 'accounting.view');
require_method('GET');
$from=$_GET['from'] ?? date('Y-m-01'); $to=$_GET['to'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$to) || $from > $to) json_response(['status'=>'error','message'=>'Invalid date range'],422);
$stmt=$pdo->prepare('SELECT coa.account_type,
  SUM(CASE WHEN coa.account_type="income" THEN jel.credit-jel.debit ELSE 0 END) income,
  SUM(CASE WHEN coa.account_type="cogs" THEN jel.debit-jel.credit ELSE 0 END) cogs,
  SUM(CASE WHEN coa.account_type="expense" THEN jel.debit-jel.credit ELSE 0 END) expenses
FROM journal_entry_lines jel JOIN journal_entries je ON je.id=jel.journal_entry_id AND je.status="posted" JOIN chart_of_accounts coa ON coa.id=jel.account_id
WHERE je.entry_date BETWEEN ? AND ? AND coa.account_type IN ("income","cogs","expense")');
$stmt->execute([$from,$to]); $r=$stmt->fetch() ?: [];
$sales=(float)($r['income']??0); $cogs=(float)($r['cogs']??0); $expenses=(float)($r['expenses']??0);
$purchases=$pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM purchase_orders WHERE deleted_at IS NULL AND DATE(order_date) BETWEEN ? AND ?"); $purchases->execute([$from,$to]);
$daily=$pdo->prepare('SELECT je.entry_date day,
  SUM(CASE WHEN coa.account_type="income" THEN jel.credit-jel.debit ELSE 0 END) sales,
  SUM(CASE WHEN coa.account_type="expense" THEN jel.debit-jel.credit ELSE 0 END) expenses
FROM journal_entry_lines jel JOIN journal_entries je ON je.id=jel.journal_entry_id AND je.status="posted" JOIN chart_of_accounts coa ON coa.id=jel.account_id
WHERE je.entry_date BETWEEN ? AND ? AND coa.account_type IN ("income","expense") GROUP BY je.entry_date ORDER BY je.entry_date');
$daily->execute([$from,$to]);
json_response(['status'=>'success','summary'=>['sales'=>round($sales,2),'cogs'=>round($cogs,2),'gross_profit'=>round($sales-$cogs,2),'expenses'=>round($expenses,2),'net_profit'=>round($sales-$cogs-$expenses,2),'purchases'=>(float)$purchases->fetchColumn()],'daily'=>$daily->fetchAll()]);
