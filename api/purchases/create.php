<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
$user=require_permission($pdo, 'purchases.create');
require_method('POST'); verify_csrf();
$payload=json_decode(file_get_contents('php://input'), true);
if (!$payload) $payload=$_POST;
$supplier_id=(int)($payload['supplier_id'] ?? 0);
$branch_id=(int)($payload['branch_id'] ?? ($user['branch_id'] ?? 1));
$paid=(float)($payload['paid_amount'] ?? 0);
$notes=trim($payload['notes'] ?? '');
$items=$payload['items'] ?? [];
if($supplier_id<=0 || $branch_id<=0 || !is_array($items) || count($items)===0){ echo json_encode(['status'=>'error','message'=>'Supplier, branch and items are required']); exit; }
try{
 $pdo->beginTransaction();
 $subtotal=0; $clean=[];
 foreach($items as $it){
   $stock_id=(int)($it['stock_id'] ?? 0); $qty=(int)($it['qty'] ?? 0); $cost=(float)($it['unit_cost'] ?? 0);
   if($stock_id<=0 || $qty<=0 || $cost<0) throw new Exception('Invalid item');
   $stmt=$pdo->prepare('SELECT product_name FROM stock WHERE id=? AND deleted_at IS NULL'); $stmt->execute([$stock_id]);
   $p=$stmt->fetch(); if(!$p) throw new Exception('Product not found');
   $line=$qty*$cost; $subtotal+=$line; $clean[]=[$stock_id,$p['product_name'],$qty,$cost,$line];
 }
 $balance=max(0,$subtotal-$paid); $payment_status=$paid<=0?'unpaid':($paid>=$subtotal?'paid':'partial');
 $po_no='PO-'.date('Ymd-His').'-'.random_int(100,999);
 $stmt=$pdo->prepare('INSERT INTO purchase_orders (po_no,supplier_id,branch_id,ordered_by,subtotal,total_amount,paid_amount,balance_amount,payment_status,po_status,notes) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
 $stmt->execute([$po_no,$supplier_id,$branch_id,$user['id'],$subtotal,$subtotal,$paid,$balance,$payment_status,'ordered',$notes]);
 $po_id=(int)$pdo->lastInsertId();
 $itemStmt=$pdo->prepare('INSERT INTO purchase_order_items (purchase_order_id,stock_id,product_name,qty,unit_cost,line_total) VALUES (?,?,?,?,?,?)');
 foreach($clean as $row){ $itemStmt->execute(array_merge([$po_id],$row)); }
 $pdo->prepare('UPDATE suppliers SET current_balance=current_balance+? WHERE id=?')->execute([$balance,$supplier_id]);
 if($paid>0){ $pdo->prepare('INSERT INTO supplier_payments (supplier_id,purchase_order_id,amount,payment_method,note,created_by) VALUES (?,?,?,?,?,?)')->execute([$supplier_id,$po_id,$paid,'cash','Payment at purchase order creation',$user['id']]); }
 $pdo->commit();
 echo json_encode(['status'=>'success','message'=>'Purchase order created successfully','po_no'=>$po_no]);
}catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); echo json_encode(['status'=>'error','message'=>'Purchase order failed: '.$e->getMessage()]); }
