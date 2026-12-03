# JANUSHAN ERP PRO — Control & Monitoring Upgrade v1 Technical Changelog

## Scope
This is a staging-only professional control upgrade. It does not add Phase 12, AI, forecasting, WhatsApp sending, native apps, ecommerce checkout, franchise, CCTV, or decorative UI changes.

## Added modules
1. Daily Closing
2. Cashier Shift Closing
3. Owner Mobile-Friendly Dashboard
4. Alerts Engine v1
5. Customer Consent Foundation
6. Loyalty Correction
7. Audit Trail Dashboard

## New database migration
- `database/migrations/006_control_monitoring_v1.sql`

## Rollback SQL
- `database/rollback/rollback_006_control_monitoring_v1_safe.sql`

## New helper files
- `app/helpers/alerts.php`
- `app/helpers/control_monitoring.php`

## Updated helper files
- `app/helpers/audit.php`
  - Added module, severity, and sensitive-action support while keeping old call signatures compatible.

## New public pages
- `public/daily_closing.php`
- `public/shifts.php`
- `public/owner_dashboard.php`
- `public/alerts.php`
- `public/audit_dashboard.php`

## New API endpoints
### Daily closing
- `api/closing/calculate.php`
- `api/closing/create.php`
- `api/closing/approve.php`
- `api/closing/list.php`

### Cashier shifts
- `api/shifts/open.php`
- `api/shifts/close.php`
- `api/shifts/list.php`

### Owner dashboard
- `api/owner/dashboard.php`

### Alerts
- `api/alerts/list.php`
- `api/alerts/action.php`
- `api/alerts/generate.php`
- `api/alerts/backup_status.php`

### Customer consent
- `api/customers/consent_update.php`
- `api/customers/export_phones.php`

### Audit dashboard
- `api/audit/list.php`

## Updated existing files
- `api/pos/create_sale.php`
  - Links POS sales to active `shift_id` when a cashier has an open shift.
  - Uses loyalty helper with `balance_after` ledger tracking.

- `api/pos/cancel_sale.php`
  - Reverses loyalty points for cancelled sales.
  - Generates sale cancellation alert.
  - Marks audit action as sensitive.

- `api/pos/return_items.php`
  - Reverses loyalty points for returned items.
  - Generates refund alert.
  - Preserves partial-return logic.

- `api/customers/create.php`
  - Captures SMS/WhatsApp/marketing opt-in foundation fields.
  - Adds consent logs when consent is captured.

- `api/customers/list.php`
  - Returns consent and opt-out fields.

- `api/customers/loyalty_adjust.php`
  - Blocks cashier manual loyalty adjustment.
  - Uses balance-after ledger tracking.

- `api/auth/login.php`
  - Generates failed-login alert and sensitive audit tagging.

- `api/expenses/create.php`
  - Generates large-expense alerts based on alert rule threshold.

- `api/inventory/adjust.php`
- `api/inventory/transfer.php`
  - Generates negative-stock-attempt alerts when stock operations are blocked.

- `public/customers.php`
  - Adds consent capture/update UI.
  - Adds restricted opt-in phone export form.

- `public/dashboard.php`
  - Adds navigation links to new control pages.

## New tests
- `tests/control_monitoring_static_tests.php`

## Updated tests
- `tests/production_smoke_tests.php`
  - Checks new control tables, columns, loyalty balance integrity, duplicate closing prevention, open-shift sanity, and customer opt-out consistency.

## Validation performed in package build environment
- PHP lint passed across all PHP files.
- JavaScript syntax check passed across public JS files.
- Existing static security test passed.
- New Control & Monitoring static test passed.

## Not yet certified
This package is not live-ready until staging migration, smoke tests, UAT, backup/restore, and owner/accountant sign-off pass.
