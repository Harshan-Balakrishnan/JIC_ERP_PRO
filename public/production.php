<?php
require_once __DIR__ . '/../app/config/db.php';
require_once __DIR__ . '/../app/middleware/auth.php';
$user = require_permission($pdo, 'production.view');
require_once __DIR__ . '/../app/helpers/session.php';
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Production - JIC ERP Pro — Janushan Ice Cream</title>
  <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
<link rel="manifest" href="manifest.webmanifest"><meta name="theme-color" content="#0b2e4f"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="default"><meta name="apple-mobile-web-app-title" content="JIC ERP PRO"><link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png"></head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark px-3">
  <a class="navbar-brand fw-bold d-inline-flex align-items-center gap-2" href="dashboard.php"><img src="assets/icons/jic-logo.jpg" alt="Janushan Ice Cream logo" class="brand-mark"><span>JIC ERP PRO</span></a>
  <div class="ms-auto"><a href="inventory.php" class="btn btn-sm btn-light me-2">Inventory</a><a href="pos.php" class="btn btn-sm btn-outline-light me-2">POS</a><a href="../api/auth/logout.php" class="btn btn-sm btn-danger">Logout</a></div>
</nav>
<main class="container-fluid p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div><h3 class="mb-0">Factory Production Management</h3><small>Recipes, raw materials, production batches, waste and finished goods</small></div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#batchModal">Create Production Batch</button>
  </div>
  <input type="hidden" id="csrf" value="<?= htmlspecialchars($csrf) ?>">
  <div class="row g-3 mb-4">
    <div class="col-md-3"><div class="glass-card m-0"><small>Production Cost This Month</small><h4 id="monthCost">Rs. 0.00</h4></div></div>
    <div class="col-md-3"><div class="glass-card m-0"><small>Completed Batches</small><h4 id="completedBatches">0</h4></div></div>
    <div class="col-md-3"><div class="glass-card m-0"><small>Raw Material Value</small><h4 id="rawValue">Rs. 0.00</h4></div></div>
    <div class="col-md-3"><div class="glass-card m-0"><small>Low Raw Materials</small><h4 id="lowRaw">0</h4></div></div>
  </div>
  <div class="row g-4">
    <div class="col-lg-5"><div class="glass-card m-0"><h5>Raw Materials</h5><div class="table-responsive"><table class="table"><thead><tr><th>Material</th><th>Qty</th><th>Unit Cost</th><th>Status</th></tr></thead><tbody id="rawRows"></tbody></table></div></div></div>
    <div class="col-lg-7"><div class="glass-card m-0"><h5>Production Batches</h5><div class="table-responsive"><table class="table"><thead><tr><th>Batch</th><th>Recipe</th><th>Planned</th><th>Produced</th><th>Cost</th><th>Status</th><th>Action</th></tr></thead><tbody id="batchRows"></tbody></table></div></div></div>
  </div>
</main>
<div class="modal fade" id="batchModal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><form id="batchForm">
  <div class="modal-header"><h5 class="modal-title">Create Production Batch</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
    <div class="col-md-6"><label>Recipe</label><select name="recipe_id" id="recipeSelect" class="form-control" required></select></div>
    <div class="col-md-3"><label>Planned Qty</label><input type="number" name="planned_qty" class="form-control" min="1" step="0.001" required></div>
    <div class="col-md-3"><label>Labour Cost</label><input type="number" name="labour_cost" class="form-control" min="0" step="0.01" value="0"></div>
    <div class="col-md-3"><label>Overhead Cost</label><input type="number" name="overhead_cost" class="form-control" min="0" step="0.01" value="0"></div>
    <div class="col-md-9"><label>Notes</label><input type="text" name="notes" class="form-control" maxlength="255" placeholder="Example: Vanilla 1KG batch for Nelukkulam shop"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Create Batch</button></div>
</form></div></div></div>
<div class="modal fade" id="completeModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form id="completeForm">
  <div class="modal-header"><h5 class="modal-title">Complete Production Batch</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>"><input type="hidden" name="batch_id" id="completeBatchId">
    <div class="col-md-6"><label>Produced Qty</label><input type="number" name="produced_qty" class="form-control" min="0.001" step="0.001" required></div>
    <div class="col-md-6"><label>Waste Qty</label><input type="number" name="waste_qty" class="form-control" min="0" step="0.001" value="0"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Complete & Add Finished Stock</button></div>
</form></div></div></div>
<script src="assets/vendor/jquery/jquery.min.js"></script>
<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/production.js"></script>
<script src="assets/js/pwa.js" defer></script></body>
</html>
