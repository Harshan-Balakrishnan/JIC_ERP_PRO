<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/response.php';

$action = $_GET['action'] ?? 'list';
$user = require_any_permission($pdo, $action === 'list' ? ['branches.view','reports.view'] : ['branches.manage']);

if ($action === 'list') {
    require_method('GET');
    $stmt = $pdo->query("SELECT id, COALESCE(branch_code, CONCAT('BR-', id)) branch_code, COALESCE(branch_name, name) branch_name, COALESCE(branch_type, type) branch_type, COALESCE(city, location) city, address, phone, manager_name, status FROM branches WHERE deleted_at IS NULL ORDER BY id DESC");
    json_response(['status'=>'success','data'=>$stmt->fetchAll()]);
}

if ($action === 'create') {
    require_method('POST');
    verify_csrf();
    $branchCode = strtoupper(trim($_POST['branch_code'] ?? ''));
    $branchName = trim($_POST['branch_name'] ?? '');
    $branchType = trim($_POST['branch_type'] ?? 'retail_shop');
    $city = trim($_POST['city'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $managerName = trim($_POST['manager_name'] ?? '');
    if ($branchCode === '' || $branchName === '') json_response(['status'=>'error','message'=>'Branch code and name are required'], 422);
    if (!in_array($branchType, ['factory','retail_shop','warehouse','van'], true)) json_response(['status'=>'error','message'=>'Invalid branch type'], 422);

    try {
        $stmt = $pdo->prepare('INSERT INTO branches (branch_code, branch_name, branch_type, name, type, city, location, address, phone, manager_name) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$branchCode, $branchName, $branchType, $branchName, $branchType, $city, $city, $address, $phone, $managerName]);
        $branchId = (int)$pdo->lastInsertId();
        log_activity($pdo, (int)$user['id'], 'branch_created', $branchCode.' '.$branchName, 'branch', $branchId);
        json_response(['status'=>'success','message'=>'Branch saved successfully','branch_id'=>$branchId]);
    } catch (PDOException $e) {
        json_response(['status'=>'error','message'=>'Branch code may already exist'], 409);
    }
}

json_response(['status'=>'error','message'=>'Invalid action'], 400);
