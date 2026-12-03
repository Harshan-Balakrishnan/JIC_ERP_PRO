<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
$user = require_login($pdo);
json_response(['status'=>'success','user'=>$user]);
