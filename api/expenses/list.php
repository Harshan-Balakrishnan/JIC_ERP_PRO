<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_permission($pdo, 'expenses.view');
$from=$_GET['from'] ?? date('Y-m-01'); $to=$_GET['to'] ?? date('Y-m-d');
$stmt=$pdo->prepare('SELECT e.id,e.expense_no,e.expense_date,b.name AS branch_name,c.name AS category_name,e.title,e.amount,e.payment_method,e.notes FROM expenses e JOIN branches b ON b.id=e.branch_id JOIN expense_categories c ON c.id=e.category_id WHERE e.deleted_at IS NULL AND e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC,e.id DESC LIMIT 300');
$stmt->execute([$from,$to]);
echo json_encode(['status'=>'success','data'=>$stmt->fetchAll()]);
?>