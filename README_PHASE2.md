# Janushan ERP Pro - Phase 2 Authentication + Owner Dashboard

## Install
1. Import `database/schema.sql` first if Phase 1 is not installed.
2. Import `database/schema_phase2_auth.sql`.
3. Open `public/login.php` through localhost.

## Production Login Notice
This historical phase document previously contained bootstrap credentials. In the production-hardened package, access must be controlled by the administrator and the seeded owner account is forced to change password after migrations.

## Included
- Secure session setup
- CSRF protection for login
- Password hashing
- Role Based Access Control foundation
- Branch table for Vavuniya Factory and Nelukkulam Retail Shop
- Owner dashboard KPIs
- Low-stock dashboard API
- Activity logging
- Logout

## Next Phase
Phase 3 should add full POS billing, sales tables, invoice numbers, sale items, stock deduction, and daily sales reports.
