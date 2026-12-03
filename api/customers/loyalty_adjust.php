<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/control_monitoring.php';
$user=require_permission($pdo, 'customers.loyalty');
require_method('POST'); verify_csrf();
if (in_array($user['role_name'] ?? '', ['Cashier'], true)) json_response(['status'=>'error','message'=>'Cashiers cannot manually adjust loyalty points. Manager/Owner approval is required.'], 403);
$id=(int)($_POST['customer_id'] ?? 0);
$points=(int)($_POST['points_change'] ?? 0);
$note=trim($_POST['note'] ?? 'Manual loyalty adjustment');
if($id<=0 || $points===0) json_response(['status'=>'error','message'=>'Customer and points are required'], 422);
try{
 $pdo->beginTransaction();
 $balance = add_loyalty_points($pdo, $id, $points, 'adjustment', null, 'manual_adjustment', $id, $note, (int)$user['id'], 'approved');
 $last = (int)$pdo->lastInsertId();
 $pdo->prepare('UPDATE customer_loyalty_ledger SET approved_by=?, approved_at=NOW() WHERE id=?')->execute([(int)$user['id'],$last]);
 log_activity($pdo, (int)$user['id'], 'loyalty_manual_adjustment', 'Manual loyalty adjustment '.$points.' points. Balance '.$balance, 'customer', $id, 'customers', 'warning', true);
 $pdo->commit();
 json_response(['status'=>'success','message'=>'Loyalty points updated','balance'=>$balance]);
}catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); json_response(['status'=>'error','message'=>'Loyalty update failed: '.$e->getMessage()], 422); }
