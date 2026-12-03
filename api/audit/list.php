<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_method('GET');
$user = require_permission($pdo, 'audit.view');
$where = '1=1'; $params=[];
if (!empty($_GET['user_id'])) { $where.=' AND al.user_id=?'; $params[]=(int)$_GET['user_id']; }
if (!empty($_GET['action'])) { $where.=' AND al.action LIKE ?'; $params[]='%'.trim((string)$_GET['action']).'%'; }
if (!empty($_GET['module'])) { $where.=' AND COALESCE(al.module, al.reference_type, "general")=?'; $params[]=trim((string)$_GET['module']); }
if (!empty($_GET['severity'])) { $where.=' AND COALESCE(al.severity,"info")=?'; $params[]=trim((string)$_GET['severity']); }
if (!empty($_GET['from'])) { $where.=' AND DATE(al.created_at)>=?'; $params[]=$_GET['from']; }
if (!empty($_GET['to'])) { $where.=' AND DATE(al.created_at)<=?'; $params[]=$_GET['to']; }
$stmt = $pdo->prepare("SELECT al.id, al.user_id, u.full_name, al.action, COALESCE(al.module, al.reference_type, 'general') module, COALESCE(al.severity,'info') severity, COALESCE(al.is_sensitive,0) is_sensitive, al.description, al.reference_type, al.reference_id, al.ip_address, al.created_at FROM activity_logs al LEFT JOIN users u ON u.id=al.user_id WHERE $where ORDER BY al.created_at DESC LIMIT 300");
$stmt->execute($params);
json_response(['status'=>'success','data'=>$stmt->fetchAll()]);
