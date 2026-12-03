<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/alerts.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_method('GET');
$user = require_permission($pdo, 'alerts.view');
$status = $_GET['status'] ?? 'open';
$allowed = ['open','acknowledged','resolved','dismissed','all'];
if (!in_array($status,$allowed,true)) $status='open';
$where = $status === 'all' ? '1=1' : 'sa.status=?';
$params = $status === 'all' ? [] : [$status];
$stmt = $pdo->prepare("SELECT sa.*, COALESCE(b.branch_name,b.name) branch_name FROM system_alerts sa LEFT JOIN branches b ON b.id=sa.branch_id WHERE $where ORDER BY FIELD(sa.severity,'critical','warning','notice','info'), sa.created_at DESC LIMIT 200");
$stmt->execute($params);
json_response(['status'=>'success','data'=>$stmt->fetchAll()]);
