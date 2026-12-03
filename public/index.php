<?php
require_once __DIR__ . '/../app/middleware/auth.php';
require_login();
header('Location: dashboard.php');
exit;
