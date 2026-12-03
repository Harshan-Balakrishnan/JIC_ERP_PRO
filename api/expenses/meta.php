<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'expenses.view');
$cats=$pdo->query("SELECT id,name FROM expense_categories WHERE status='active' AND deleted_at IS NULL ORDER BY name")->fetchAll();
$branches=$pdo->query("SELECT id,name FROM branches WHERE status='active' AND deleted_at IS NULL ORDER BY name")->fetchAll();
$accounts=$pdo->query("SELECT id,branch_id,account_name,current_balance FROM cash_accounts WHERE status='active' AND deleted_at IS NULL ORDER BY account_name")->fetchAll();
echo json_encode(['status'=>'success','categories'=>$cats,'branches'=>$branches,'accounts'=>$accounts]);
?>