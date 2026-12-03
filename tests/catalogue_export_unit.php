<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/helpers/catalogue_export.php';
function expect(bool $ok, string $msg): void { if (!$ok) throw new RuntimeException($msg); }
$mapping=['sku'=>'TEST-CUP','locationId'=>'TEST-VAN','stockId'=>1,'sourceType'=>'van','sourceId'=>2];
$stock=['product_name'=>'Synthetic cup','price'=>'125.25','status'=>'active','current_stock'=>999,'reorder_level'=>5];
expect(count(validate_catalogue_mapping([$mapping]))===1,'valid mapping');
try {validate_catalogue_mapping([$mapping,$mapping]); throw new RuntimeException('Duplicates accepted');} catch(InvalidArgumentException $e) {}
expect(catalogue_item($mapping,$stock,null,null)['availability']==='unknown','missing stock is unknown, not factory fallback');
expect(catalogue_item($mapping,$stock,0,5)['availability']==='sold-out','zero stock');
expect(catalogue_item($mapping,$stock,3,5)['availability']==='low-stock','low stock');
expect(catalogue_item($mapping,$stock,8,5)['priceMinor']===12525,'exact decimal price');
$inactive=$stock; $inactive['status']='inactive';
expect(catalogue_item($mapping,$inactive,8,5)['priceMinor']===null,'inactive price withheld');
$items=[catalogue_item($mapping,$stock,3,5)];
expect(catalogue_projection($items,'2026-12-03')['items']===$items,'projection shape');
try {catalogue_business_date('2026-02-30'); throw new RuntimeException('invalid date accepted');} catch(InvalidArgumentException $e) {}
echo "Catalogue projection tests passed\n";
