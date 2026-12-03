<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../app/config/db.php';
require_once __DIR__ . '/../app/middleware/auth.php';
require_once __DIR__ . '/../app/helpers/session.php';
require_once __DIR__ . '/../app/helpers/security.php';
require_once __DIR__ . '/../app/helpers/audit.php';
require_once __DIR__ . '/../app/helpers/inventory.php';
require_once __DIR__ . '/../app/helpers/response.php';

$user = require_permission($pdo, 'products.manage');
require_method('POST');
verify_csrf();

try {
    $category_id = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
    $product_name = trim($_POST['product_name'] ?? '');
    $barcode = trim($_POST['barcode'] ?? '');
    $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
    $cost_price = filter_input(INPUT_POST, 'cost_price', FILTER_VALIDATE_FLOAT, ['options' => ['default' => 0]]);
    $opening_stock = filter_input(INPUT_POST, 'opening_stock', FILTER_VALIDATE_INT, ['options'=>['default'=>0,'min_range'=>0]]);
    $reorder_level = filter_input(INPUT_POST, 'reorder_level', FILTER_VALIDATE_INT, ['options'=>['default'=>10,'min_range'=>0]]);

    if (!$category_id) json_response(['status'=>'error','message'=>'Please select a valid category.'], 422);
    if ($product_name === '' || mb_strlen($product_name) > 180) json_response(['status'=>'error','message'=>'Please enter a valid product name.'], 422);
    if ($price === false || $price < 0) json_response(['status'=>'error','message'=>'Please enter a valid selling price.'], 422);
    if ($cost_price === false || $cost_price < 0) json_response(['status'=>'error','message'=>'Please enter a valid cost price.'], 422);

    $stmt = $pdo->prepare('SELECT id FROM categories WHERE id = ? AND deleted_at IS NULL AND status = "active"');
    $stmt->execute([$category_id]);
    if (!$stmt->fetch()) json_response(['status'=>'error','message'=>'Category not found.'], 404);

    $image_path = secure_product_image_upload('image');

    $pdo->beginTransaction();
    $sql = 'INSERT INTO stock (category_id, product_name, barcode, price, cost_price, image_path, opening_stock, current_stock, reorder_level) VALUES (:category_id,:product_name,:barcode,:price,:cost_price,:image_path,:opening_stock,:current_stock,:reorder_level)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':category_id'=>$category_id,
        ':product_name'=>$product_name,
        ':barcode'=>$barcode !== '' ? $barcode : null,
        ':price'=>$price,
        ':cost_price'=>$cost_price,
        ':image_path'=>$image_path,
        ':opening_stock'=>$opening_stock,
        ':current_stock'=>$opening_stock,
        ':reorder_level'=>$reorder_level,
    ]);
    $stockId = (int)$pdo->lastInsertId();
    if ($opening_stock > 0) {
        insert_stock_movement($pdo, [
            'stock_id' => $stockId, 'branch_id' => null, 'movement_type' => 'opening',
            'qty_change' => $opening_stock, 'balance_after' => $opening_stock,
            'reference_type' => 'stock_opening', 'reference_id' => $stockId,
            'note' => 'Opening quantity recorded when product was created', 'created_by' => (int)$user['id']
        ]);
    }
    log_activity($pdo, (int)$user['id'], 'product_created', 'Product '.$product_name, 'stock', $stockId);
    $pdo->commit();

    json_response(['status'=>'success','message'=>'Product saved successfully in JIC ERP Pro.','stock_id'=>$stockId]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Product insert failed: '.$e->getMessage());
    json_response(['status'=>'error','message'=>$e instanceof RuntimeException ? $e->getMessage() : 'Product save failed.'], 500);
}
