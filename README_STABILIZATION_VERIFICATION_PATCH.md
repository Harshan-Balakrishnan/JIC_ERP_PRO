# JANUSHAN ERP PRO — Verification Patch Notes

This patched package is based on the uploaded stabilized release and fixes issues found during an independent static verification pass.

## Fixes added
- Fixed `tests/production_smoke_tests.php` column checks for `source_location_type` and `destination_location_type`.
- Fixed journal balance smoke-test logic to use `journal_entries.total_debit` / `total_credit` and journal line totals.
- Added forced password-change enforcement after login.
- Added `api/auth/change_password.php`, `public/change_password.php`, and frontend JS for password rotation.
- Stored `force_password_change` in the session and redirects forced users to password change before normal ERP use.
- Removed the unauthenticated public product-entry landing page.
- Added protected `public/product_stock.php` with CSRF token support.
- Updated product-stock JavaScript to send CSRF headers.
- Updated `public/.htaccess` to prefer `index.php`.
- Removed `franchise` from the branch type enum/API options to stay within the no-expansion-module constraint.

## Still requires staging validation
- Apply migrations on a staging database.
- Run `php tests/production_smoke_tests.php`.
- Complete UAT for POS, returns, purchases, production, payroll, inventory transfers, accounting reports, and backup/restore.
- Complete a frontend output-escaping review for table-rendered JavaScript templates before public production exposure.
