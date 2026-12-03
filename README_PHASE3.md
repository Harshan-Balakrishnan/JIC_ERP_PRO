# Janushan ERP Pro - Phase 3 POS Sales Module

## Install Order
1. Import `database/schema.sql` if starting fresh.
2. Import `database/schema_phase2_auth.sql`.
3. Import `database/schema_phase3_pos_sales.sql`.
4. Open `public/login.php`.

## Production Login Notice
This historical phase document previously contained bootstrap credentials. In the production-hardened package, access must be controlled by the administrator and the seeded owner account is forced to change password after migrations.

## New in Phase 3
- POS billing page: `public/pos.php`
- Product search API
- Cart system with quantity validation
- Secure sale creation API
- MySQL transaction-based invoice saving
- Automatic stock deduction
- Sale items table
- Stock movements table
- Daily sales report page
- Top selling products report
- Payment method and paid/balance tracking

## Important
Before selling a product, update its stock quantity in the stock table or through the stock entry screen. Products with zero stock cannot be sold.

## Next Phase
Phase 4 should add full inventory movements: stock in, stock out, damages, stock transfer, batch tracking, and branch-wise stock control.
