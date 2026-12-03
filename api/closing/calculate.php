<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/control_monitoring.php';
require_once __DIR__ . '/../../app/helpers/response.php';
require_method('GET');
$user = require_permission($pdo, 'closing.view');
$branchId = (int)($_GET['branch_id'] ?? ($user['branch_id'] ?? 0));
$date = cm_date((string)($_GET['closing_date'] ?? date('Y-m-d')));
$openingCash = (float)($_GET['opening_cash'] ?? 0);
if ($branchId <= 0) json_response(['status'=>'error','message'=>'Branch is required.'], 422);
$totals = daily_closing_totals($pdo, $branchId, $date);
$totals['opening_cash'] = cm_money($openingCash);
$totals['expected_cash'] = expected_cash($openingCash, $totals['cash_sales'], $totals['expenses_paid'], $totals['refunds_paid']);
json_response(['status'=>'success','data'=>$totals]);
