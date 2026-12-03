<?php
require_once __DIR__ . '/../app/config/db.php';
require_once __DIR__ . '/../app/middleware/auth.php';
$user = require_permission($pdo, 'orders.view');
require_once __DIR__ . '/../app/helpers/session.php';
$csrf = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Online Orders - JIC ERP Pro — Janushan Ice Cream</title>
  <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="manifest" href="manifest.webmanifest">
  <meta name="theme-color" content="#0b2e4f">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="JIC ERP PRO">
  <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark topbar">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold d-inline-flex align-items-center gap-2" href="dashboard.php">
      <img src="assets/icons/jic-logo.jpg" alt="Janushan Ice Cream logo" class="brand-mark"><span>JIC ERP PRO</span>
    </a>
    <a class="btn btn-light btn-sm ms-auto" href="dashboard.php">Dashboard</a>
  </div>
</nav>
<main class="container-fluid p-3 p-lg-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h3 class="mb-0">Online Orders</h3>
      <small>Branch-scoped customer orders, bank verification and fulfilment</small>
    </div>
    <button id="refreshOrders" class="btn btn-outline-primary">Refresh orders</button>
  </div>
  <input type="hidden" id="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
  <div class="alert alert-warning" role="note">
    <strong>Payment safety:</strong> Check the actual bank account transaction and exact credited amount before verifying. A customer receipt screenshot alone is not proof of payment.
  </div>
  <section class="glass-card m-0">
    <div class="row g-2 align-items-end mb-3">
      <div class="col-sm-6 col-lg-3">
        <label for="orderStatusFilter" class="form-label">Order status</label>
        <select id="orderStatusFilter" class="form-control">
          <option value="">All statuses</option>
          <option value="pending_payment">Awaiting payment</option>
          <option value="payment_review">Payment review</option>
          <option value="paid">Paid</option>
          <option value="preparing">Preparing</option>
          <option value="ready">Ready</option>
          <option value="fulfilled">Fulfilled</option>
          <option value="expired">Expired</option>
          <option value="reconciliation_required">Reconciliation required</option>
          <option value="cancelled">Cancelled</option>
        </select>
      </div>
      <div class="col-sm-6 col-lg-2">
        <label for="orderLimit" class="form-label">Rows</label>
        <select id="orderLimit" class="form-control">
          <option value="25">25</option><option value="50" selected>50</option><option value="100">100</option>
        </select>
      </div>
      <div class="col-lg-7 text-lg-end">
        <small id="ordersMessage" class="text-muted" role="status" aria-live="polite">Loading orders…</small>
      </div>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle">
        <thead><tr><th>Order</th><th>Customer</th><th>Branch</th><th>Items</th><th>Total</th><th>Status</th><th>Created</th><th>Action</th></tr></thead>
        <tbody id="onlineOrderRows"><tr><td colspan="8" class="text-center text-muted">Loading…</td></tr></tbody>
      </table>
    </div>
    <div class="d-flex justify-content-between align-items-center">
      <small id="pageInfo" class="text-muted"></small>
      <button id="olderOrders" class="btn btn-sm btn-outline-secondary" disabled>Load older orders</button>
    </div>
  </section>
</main>

<div class="modal fade" id="verifyPaymentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form id="verifyPaymentForm">
        <div class="modal-header">
          <h5 class="modal-title">Verify bank payment</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="verifyOrderId">
          <p class="mb-1">Order: <strong id="verifyOrderNumber"></strong></p>
          <p>Expected amount: <strong id="verifyExpectedAmount"></strong></p>
          <div class="mb-3">
            <label for="bankReference" class="form-label">Bank transaction reference</label>
            <input id="bankReference" class="form-control" maxlength="120" autocomplete="off" required>
          </div>
          <div class="mb-3">
            <label for="bankAmount" class="form-label">Amount credited (LKR)</label>
            <input id="bankAmount" type="number" min="0.01" step="0.01" class="form-control" required>
          </div>
          <div class="small text-muted">This action records your manual bank-side verification. It does not connect to or query the bank automatically.</div>
          <div id="verifyError" class="text-danger small mt-2" role="alert"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button id="confirmBankPayment" type="submit" class="btn btn-primary">Confirm verified payment</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script src="assets/vendor/jquery/jquery.min.js"></script>
<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/online_orders.js"></script>
<script src="assets/js/pwa.js" defer></script>
</body>
</html>
