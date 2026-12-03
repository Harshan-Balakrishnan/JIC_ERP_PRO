<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/security.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/response.php';
$user=require_permission($pdo,'products.manage');
require_method('POST'); verify_csrf();
$id=filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT);
$name=trim((string)($_POST['product_name']??''));
$nameTa=trim((string)($_POST['product_name_ta']??''));
$nameSi=trim((string)($_POST['product_name_si']??''));
$categoryId=filter_input(INPUT_POST,'category_id',FILTER_VALIDATE_INT);
$barcode=trim((string)($_POST['barcode']??''));
$price=filter_input(INPUT_POST,'price',FILTER_VALIDATE_FLOAT);
$cost=filter_input(INPUT_POST,'cost_price',FILTER_VALIDATE_FLOAT);
$reorder=filter_input(INPUT_POST,'reorder_level',FILTER_VALIDATE_INT);
$status=(string)($_POST['status']??'active');
if(!$id || !$categoryId || $name==='' || mb_strlen($name)>180 || mb_strlen($nameTa)>180 || mb_strlen($nameSi)>180 || $price===false || $price===null || $price<0 || $cost===false || $cost===null || $cost<0 || $reorder===false || $reorder===null || $reorder<0 || !in_array($status,['active','inactive'],true)) json_response(['status'=>'error','message'=>'Check the product fields and try again.'],422);
$cat=$pdo->prepare("SELECT id FROM categories WHERE id=? AND status='active' AND deleted_at IS NULL"); $cat->execute([$categoryId]); if(!$cat->fetch()) json_response(['status'=>'error','message'=>'Selected category is unavailable.'],422);
if($barcode!==''){ $dup=$pdo->prepare('SELECT id FROM stock WHERE barcode=? AND id<>? AND deleted_at IS NULL LIMIT 1'); $dup->execute([$barcode,$id]); if($dup->fetch()) json_response(['status'=>'error','message'=>'That barcode is already assigned to another product.'],422); }
$oldStmt=$pdo->prepare('SELECT id,product_name,product_name_ta,product_name_si,image_path,price,cost_price,status,barcode FROM stock WHERE id=? AND deleted_at IS NULL'); $oldStmt->execute([$id]); $old=$oldStmt->fetch(); if(!$old) json_response(['status'=>'error','message'=>'Product not found.'],404);
$imagePath=(string)($old['image_path']??'');
try {
  $uploaded=secure_product_image_upload('image');
  if($uploaded!==null) $imagePath=$uploaded;
  $pdo->beginTransaction();
  $sql='UPDATE stock SET category_id=?,product_name=?,product_name_ta=?,product_name_si=?,barcode=?,price=?,cost_price=?,image_path=?,reorder_level=?,status=?,updated_at=NOW() WHERE id=? AND deleted_at IS NULL';
  $st=$pdo->prepare($sql); $st->execute([$categoryId,$name,$nameTa!==''?$nameTa:null,$nameSi!==''?$nameSi:null,$barcode!==''?$barcode:null,$price,$cost,$imagePath!==''?$imagePath:null,$reorder,$status,$id]);
  $before='name='.$old['product_name'].'; price='.$old['price'].'; cost='.$old['cost_price'].'; status='.$old['status'];
  $after='name='.$name.'; ta='.$nameTa.'; si='.$nameSi.'; price='.$price.'; cost='.$cost.'; status='.$status;
  log_activity($pdo,(int)$user['id'],'product_updated','Product #'.$id.' | BEFORE: '.$before.' | AFTER: '.$after,'stock',$id);
  $pdo->commit();
  if($uploaded!==null && !empty($old['image_path'])) { $base=realpath(__DIR__.'/../../storage/uploads/products'); $oldFile=realpath(__DIR__.'/../../'.ltrim((string)$old['image_path'],'/')); if($base && $oldFile && str_starts_with($oldFile,$base.DIRECTORY_SEPARATOR) && is_file($oldFile)) @unlink($oldFile); }
  json_response(['status'=>'success','message'=>'Product details updated. Stock quantity was not changed.']);
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); if(isset($uploaded) && $uploaded!==null){$newFile=realpath(__DIR__.'/../../'.ltrim($uploaded,'/'));$base=realpath(__DIR__.'/../../storage/uploads/products');if($newFile&&$base&&str_starts_with($newFile,$base.DIRECTORY_SEPARATOR)&&is_file($newFile))@unlink($newFile);} error_log('Product update failed: '.$e->getMessage()); json_response(['status'=>'error','message'=>$e instanceof RuntimeException?$e->getMessage():'Product update failed. No stock quantity was changed.'],400); }
