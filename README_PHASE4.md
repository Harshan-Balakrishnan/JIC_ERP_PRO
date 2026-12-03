# Janushan ERP Pro - Phase 4 Inventory Management

Adds full inventory control foundation for Janushan Ice Cream Company.

## New Features
- Inventory dashboard
- Stock in
- Stock out
- Damaged stock
- Expired stock
- Stock correction
- Low stock alert counter
- Stock valuation
- Stock movement ledger
- Batch number and expiry-date-ready columns
- Inventory adjustment audit table
- Role permissions for inventory

## Install / Upgrade
1. Import previous Phase 1, Phase 2, and Phase 3 SQL files if not already imported.
2. Import `database/schema_phase4_inventory.sql`.
3. Open `/public/inventory.php` after login.
4. View stock ledger at `/public/stock_ledger.php`.

## Security
- Login required
- Permission validation
- CSRF validation for stock movements
- PDO prepared statements
- Transaction-safe stock updates with row locking

## Recommended Next Phase
Phase 5 should add Purchase Management: suppliers, purchase orders, goods receiving, supplier payments, and automatic stock-in from purchases.
