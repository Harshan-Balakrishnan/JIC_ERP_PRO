<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_any_permission($pdo,['inventory.view','products.manage','pos.view']);
require_method('GET');
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT); if(!$id || $id<1){http_response_code(404);exit;}
$st=$pdo->prepare('SELECT image_path FROM stock WHERE id=? AND deleted_at IS NULL'); $st->execute([$id]); $path=$st->fetchColumn();
if(!is_string($path)||$path===''){http_response_code(404);header('Cache-Control: no-store');exit;}
$base=realpath(__DIR__.'/../../storage/uploads/products'); $file=realpath(__DIR__.'/../../'.ltrim($path,'/'));
if(!$base||!$file||!str_starts_with($file,$base.DIRECTORY_SEPARATOR)||!is_file($file)){http_response_code(404);exit;}
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file); if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)){http_response_code(415);exit;}
header('Content-Type: '.$mime); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=300'); header('Content-Length: '.filesize($file)); readfile($file);
