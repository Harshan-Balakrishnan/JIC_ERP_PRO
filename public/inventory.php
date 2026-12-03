<?php
require_once __DIR__ . '/../app/config/db.php';
require_once __DIR__ . '/../app/middleware/auth.php';
$user = require_permission($pdo, 'inventory.view');
require_once __DIR__ . '/../app/helpers/session.php';
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Inventory - JIC ERP Pro — Janushan Ice Cream</title>
  <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
<link rel="manifest" href="manifest.webmanifest"><meta name="theme-color" content="#0b2e4f"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="default"><meta name="apple-mobile-web-app-title" content="JIC ERP PRO"><link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png"></head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark px-3">
  <a class="navbar-brand fw-bold d-inline-flex align-items-center gap-2" href="dashboard.php"><img src="assets/icons/jic-logo.jpg" alt="Janushan Ice Cream logo" class="brand-mark"><span>JIC ERP PRO</span></a>
  <div class="ms-auto"><a href="pos.php" class="btn btn-sm btn-light me-2">POS</a><a href="sales_report.php" class="btn btn-sm btn-outline-light me-2">Sales</a><a href="../api/auth/logout.php" class="btn btn-sm btn-danger">Logout</a></div>
</nav>
<main class="container-fluid p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div><h3 class="mb-0">Inventory Management</h3><small>Stock in, stock out, damage, expiry, reorder alerts, valuation</small></div>
    <div class="d-flex gap-2"><a class="btn btn-outline-primary" href="products.php">Manage Products / Photos</a><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#adjustModal">New Stock Movement</button></div>
  </div>
  <input type="hidden" id="csrf" value="<?= htmlspecialchars($csrf) ?>">
  <div class="row g-3 mb-4">
    <div class="col-md-3"><div class="glass-card m-0"><small>Total Stock Value</small><h4 id="stockValue">Rs. 0.00</h4></div></div>
    <div class="col-md-3"><div class="glass-card m-0"><small>Total Units</small><h4 id="totalUnits">0</h4></div></div>
    <div class="col-md-3"><div class="glass-card m-0"><small>Low Stock Items</small><h4 id="lowStockCount">0</h4></div></div>
    <div class="col-md-3"><div class="glass-card m-0"><small>Damaged/Expired Month</small><h4 id="damageMonth">0</h4></div></div>
  </div>
  <div class="glass-card m-0 mb-4">
    <div class="row g-2">
      <div class="col-md-5"><input id="search" class="form-control" placeholder="Search product, barcode, batch..."></div>
      <div class="col-md-3"><select id="stockFilter" class="form-control"><option value="">All Stock</option><option value="low">Low Stock Only</option><option value="expired">Expired Only</option></select></div>
      <div class="col-md-2"><button id="refreshBtn" class="btn btn-dark w-100">Refresh</button></div>
    </div>
  </div>
  <div class="glass-card m-0">
    <h5>Stock List</h5>
    <div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Photo</th><th>Product</th><th>Category</th><th>Batch</th><th>Price</th><th>Stock</th><th>Reorder</th><th>Value</th><th>Expiry</th><th>Status</th></tr></thead><tbody id="inventoryRows"></tbody></table></div>
  </div>
</main>
<div class="modal fade" id="adjustModal" tabindex="-1">
  <div class="modal-dialog modal-lg"><div class="modal-content">
    <form id="adjustForm">
      <div class="modal-header"><h5 class="modal-title">New Stock Movement</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body row g-3">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <div class="col-md-6"><label>Product</label><select name="stock_id" id="productSelect" class="form-control" required></select></div>
        <div class="col-md-3"><label>Type</label><select name="adjustment_type" class="form-control" required><option value="stock_in">Stock In</option><option value="stock_out">Stock Out</option><option value="damage">Damaged Stock</option><option value="expired">Expired Stock</option><option value="correction">Stock Correction</option></select></div>
        <div class="col-md-3"><label>Quantity</label><input type="number" name="qty" class="form-control" min="1" required></div>
        <div class="col-md-12"><label>Reason</label><input type="text" name="reason" class="form-control" maxlength="255" required placeholder="Example: Factory production batch received"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save Movement</button></div>
    </form>
  </div></div>
</div>
<script src="assets/vendor/jquery/jquery.min.js"></script>
<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/inventory.js"></script>
<script src="assets/js/pwa.js" defer></script></body>
</html>
