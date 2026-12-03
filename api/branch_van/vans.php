<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/session.php';
require_once __DIR__ . '/../../app/helpers/audit.php';
require_once __DIR__ . '/../../app/helpers/accounting.php';
require_once __DIR__ . '/../../app/helpers/response.php';

$action = $_GET['action'] ?? 'list';
$user = require_any_permission($pdo, in_array($action, ['list'], true) ? ['vans.view','reports.view'] : ['vans.manage']);

if ($action === 'list') {
    require_method('GET');
    $stmt = $pdo->query('SELECT v.*, COALESCE(b.branch_name, b.name) AS branch_name FROM vans v LEFT JOIN branches b ON b.id = v.assigned_branch_id WHERE v.deleted_at IS NULL ORDER BY v.id DESC');
    json_response(['status'=>'success','data'=>$stmt->fetchAll()]);
}

if ($action === 'create') {
    require_method('POST'); verify_csrf();
    $vanCode = strtoupper(trim($_POST['van_code'] ?? ''));
    $vehicleNo = strtoupper(trim($_POST['vehicle_no'] ?? ''));
    $vanName = trim($_POST['van_name'] ?? '');
    $driverName = trim($_POST['driver_name'] ?? '');
    $driverPhone = trim($_POST['driver_phone'] ?? '');
    $assignedBranchId = ($_POST['assigned_branch_id'] ?? '') !== '' ? (int)$_POST['assigned_branch_id'] : null;
    $status = trim($_POST['status'] ?? 'active');
    if ($vanCode === '' || $vehicleNo === '') json_response(['status'=>'error','message'=>'Van code and vehicle number are required'], 422);
    if (!in_array($status, ['active','maintenance','inactive'], true)) json_response(['status'=>'error','message'=>'Invalid van status'], 422);
    try {
        $stmt = $pdo->prepare('INSERT INTO vans (van_code, vehicle_no, van_name, driver_name, driver_phone, assigned_branch_id, status) VALUES (?,?,?,?,?,?,?)');
        $stmt->execute([$vanCode,$vehicleNo,$vanName,$driverName,$driverPhone,$assignedBranchId,$status]);
        $vanId = (int)$pdo->lastInsertId();
        log_activity($pdo, (int)$user['id'], 'van_created', $vanCode.' '.$vehicleNo, 'van', $vanId);
        json_response(['status'=>'success','message'=>'Mobile van saved successfully','van_id'=>$vanId]);
    } catch (PDOException $e) {
        json_response(['status'=>'error','message'=>'Van code or vehicle number already exists'], 409);
    }
}

if ($action === 'save_collection') {
    require_method('POST'); verify_csrf();
    $vanId = (int)($_POST['van_id'] ?? 0);
    $businessDate = trim($_POST['business_date'] ?? '');
    $cashSales = (float)($_POST['cash_sales'] ?? 0);
    $cardSales = (float)($_POST['card_sales'] ?? 0);
    $onlineSales = (float)($_POST['online_sales'] ?? 0);
    $expenses = (float)($_POST['expenses'] ?? 0);
    $handedOver = (float)($_POST['handed_over_amount'] ?? 0);
    if ($vanId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $businessDate)) json_response(['status'=>'error','message'=>'Van and valid date are required'], 422);
    if ($cashSales < 0 || $cardSales < 0 || $onlineSales < 0 || $expenses < 0 || $handedOver < 0) json_response(['status'=>'error','message'=>'Amounts cannot be negative'], 422);
    try {
        $pdo->beginTransaction();
        $van = $pdo->prepare('SELECT assigned_branch_id FROM vans WHERE id=? AND deleted_at IS NULL FOR UPDATE');
        $van->execute([$vanId]);
        $vanRow = $van->fetch();
        if (!$vanRow) throw new RuntimeException('Van not found');
        $stmt = $pdo->prepare('INSERT INTO van_collections (van_id,business_date,cash_sales,card_sales,online_sales,expenses,handed_over_amount,created_by) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->execute([$vanId,$businessDate,$cashSales,$cardSales,$onlineSales,$expenses,$handedOver,$user['id']]);
        $collectionId = (int)$pdo->lastInsertId();
        post_van_collection_accounting($pdo, $collectionId, (int)($vanRow['assigned_branch_id'] ?? 0), $cashSales+$cardSales+$onlineSales, $expenses, $handedOver, (int)$user['id']);
        log_activity($pdo, (int)$user['id'], 'van_collection_saved', 'Van collection '.$businessDate, 'van_collection', $collectionId);
        $pdo->commit();
        json_response(['status'=>'success','message'=>'Van collection saved successfully','collection_id'=>$collectionId]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['status'=>'error','message'=>$e->getMessage()], 422);
    }
}

json_response(['status'=>'error','message'=>'Invalid action'], 400);
