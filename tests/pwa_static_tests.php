<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$required = [
    'public/manifest.webmanifest','public/service-worker.js','public/offline.html',
    'public/assets/js/pwa.js','public/assets/icons/icon-192.png','public/assets/icons/icon-512.png'
];
$errors=[];
foreach($required as $file){ if(!is_file($root.'/'.$file) || filesize($root.'/'.$file)===0){$errors[]="Missing/empty: $file";} }
$manifest=json_decode((string)@file_get_contents($root.'/public/manifest.webmanifest'), true);
foreach(['name','short_name','start_url','scope','display','icons'] as $key){if(!isset($manifest[$key])){$errors[]="Manifest key missing: $key";}}
$sw=(string)@file_get_contents($root.'/public/service-worker.js');
if(strpos($sw,"url.pathname.includes('/api/')")===false){$errors[]='Service worker API exclusion missing';}
if(strpos($sw,"url.pathname.endsWith('.php')")===false){$errors[]='Service worker PHP exclusion missing';}
foreach(glob($root.'/public/*.php') as $page){$html=(string)file_get_contents($page); if(stripos($html,'<html')!==false){if(strpos($html,'manifest.webmanifest')===false)$errors[]='Manifest not linked: '.basename($page); if(strpos($html,'assets/js/pwa.js')===false)$errors[]='PWA JS not linked: '.basename($page);}}
if($errors){fwrite(STDERR,"PWA TEST FAILED
- ".implode("
- ",$errors)."
");exit(1);} echo "PASS: PWA files and safe-cache rules validated.
";
