<?php
require_once __DIR__ . '/../app/config/db.php';
require_once __DIR__ . '/../app/middleware/auth.php';
$user = require_permission($pdo, 'inventory.view');
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Stock Ledger</title><link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="assets/css/style.css"><link rel="manifest" href="manifest.webmanifest"><meta name="theme-color" content="#0b2e4f"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="default"><meta name="apple-mobile-web-app-title" content="JIC ERP PRO"><link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png"></head><body>
<nav class="navbar navbar-dark bg-dark px-3"><a class="navbar-brand fw-bold d-inline-flex align-items-center gap-2" href="dashboard.php"><img src="assets/icons/jic-logo.jpg" alt="Janushan Ice Cream logo" class="brand-mark"><span>JIC ERP PRO</span></a><div><a href="inventory.php" class="btn btn-light btn-sm">Inventory</a></div></nav>
<main class="container-fluid p-4"><div class="glass-card m-0"><h3>Stock Movement Ledger</h3><div class="table-responsive"><table class="table table-hover"><thead><tr><th>Date</th><th>Product</th><th>Type</th><th>Qty Change</th><th>Balance</th><th>Note</th></tr></thead><tbody id="ledgerRows"></tbody></table></div></div></main>
<script src="assets/vendor/jquery/jquery.min.js"></script><script src="assets/js/stock_ledger.js"></script><script src="assets/js/pwa.js" defer></script></body></html>
