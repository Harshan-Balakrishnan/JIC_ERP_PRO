<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/accounting.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_once __DIR__ . '/../../app/helpers/response.php';
$user=require_permission($pdo, 'expenses.create');
require_method('POST');
verify_csrf();
$branch_id=(int)($_POST['branch_id'] ?? 0); $category_id=(int)($_POST['category_id'] ?? 0); $cash_account_id=($_POST['cash_account_id'] ?? '')!==''?(int)$_POST['cash_account_id']:null;
$title=trim($_POST['title'] ?? ''); $amount=(float)($_POST['amount'] ?? 0); $date=$_POST['expense_date'] ?? date('Y-m-d'); $method=$_POST['payment_method'] ?? 'cash'; $notes=trim($_POST['notes'] ?? '');
if ($branch_id<1 || $category_id<1 || $title==='' || $amount<=0) { echo json_encode(['status'=>'error','message'=>'Please fill all required fields correctly']); exit; }
try{
 $pdo->beginTransaction();
 $expense_no='EXP'.date('YmdHis').random_int(10,99);
 $stmt=$pdo->prepare('INSERT INTO expenses (expense_no,branch_id,category_id,cash_account_id,expense_date,title,amount,payment_method,notes,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)');
 $stmt->execute([$expense_no,$branch_id,$category_id,$cash_account_id,$date,$title,$amount,$method,$notes,$user['id']]);
 $expense_id=(int)$pdo->lastInsertId();
 $balance=null;
 if ($cash_account_id) { $pdo->prepare('UPDATE cash_accounts SET current_balance=current_balance-? WHERE id=?')->execute([$amount,$cash_account_id]); $b=$pdo->prepare('SELECT current_balance FROM cash_accounts WHERE id=?'); $b->execute([$cash_account_id]); $balance=(float)$b->fetchColumn(); }
 $ft=$pdo->prepare('INSERT INTO finance_transactions (branch_id,cash_account_id,transaction_date,transaction_type,reference_type,reference_id,description,debit,credit,balance_after,created_by) VALUES (?,?,NOW(),?,?,?,?,?,?,?,?)');
 $ft->execute([$branch_id,$cash_account_id,'expense','expense',$expense_id,$title,$amount,0,$balance,$user['id']]);
 post_expense_accounting($pdo, $expense_id, $branch_id, $amount, $title, (int)$user['id'], $method);
 alert_large_expense_if_needed($pdo, $expense_id, $branch_id, $amount, $title, (int)$user['id']);
 log_activity($pdo, (int)$user['id'], 'expense_created', $expense_no.' '.$title, 'expense', $expense_id);
 $pdo->commit(); echo json_encode(['status'=>'success','message'=>'Expense saved successfully','expense_no'=>$expense_no]);
}catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); http_response_code(500); echo json_encode(['status'=>'error','message'=>'Expense save failed']); }
?>