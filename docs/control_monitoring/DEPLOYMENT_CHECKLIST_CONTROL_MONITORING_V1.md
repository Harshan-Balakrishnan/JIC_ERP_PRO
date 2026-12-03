# Staging Deployment Checklist — Control & Monitoring Upgrade v1

## Strict rule
Deploy to staging first. Do not modify live production directly.

## 1. Pre-deployment
- [ ] Confirm current live production backup exists.
- [ ] Copy live production database to staging.
- [ ] Copy live production files to staging.
- [ ] Confirm staging `.env` points to staging DB only.
- [ ] Confirm `APP_ENV=staging` and `APP_DEBUG=false`.

## 2. Upload package
- [ ] Upload upgraded package ZIP to staging area.
- [ ] Extract to staging folder.
- [ ] Confirm new files exist:
  - `database/migrations/006_control_monitoring_v1.sql`
  - `public/daily_closing.php`
  - `public/shifts.php`
  - `public/owner_dashboard.php`
  - `public/alerts.php`
  - `public/audit_dashboard.php`

## 3. Update cPanel root `.htaccess` routes
If clean URL routing is used, add these new page routes to the existing RewriteRule list:

```apache
owner_dashboard|daily_closing|shifts|alerts|audit_dashboard
```

Example route fragment:

```apache
RewriteRule ^(login|index|dashboard|pos|sales_report|inventory|stock_ledger|suppliers|purchases|customers|employees|attendance|payroll|production|expenses|accounting|change_password|product_stock|owner_dashboard|daily_closing|shifts|alerts|audit_dashboard)\.php$ public/$1.php [L]
```

## 4. Run static checks before DB migration

```bash
php tests/static_security_tests.php
php tests/control_monitoring_static_tests.php
```

Both must pass.

## 5. Apply database migration

```bash
mysql -u STAGING_DB_USER -p STAGING_DB_NAME < database/migrations/006_control_monitoring_v1.sql
```

Or import through phpMyAdmin.

## 6. Run smoke test

```bash
php tests/production_smoke_tests.php
```

Must pass.

## 7. UAT
Complete `docs/control_monitoring/UAT_CHECKLIST_CONTROL_MONITORING_V1.md`.

## 8. Backup/restore drill
- [ ] Backup staging DB after migration.
- [ ] Restore into restore-test DB.
- [ ] Run smoke test against restore DB.

## 9. Go/no-go for live deployment
Only approve live deployment if:
- [ ] Static tests pass.
- [ ] Smoke tests pass.
- [ ] UAT passes.
- [ ] Trial balance still balances.
- [ ] No negative stock.
- [ ] Cash closing calculations are correct.
- [ ] Customer opt-out is enforced.
- [ ] Owner dashboard is blocked for cashier.
- [ ] Customer phone export is blocked for cashier.
- [ ] Backup/restore drill passes.

## 10. Rollback
If staging fails before live deployment:

```bash
mysql -u STAGING_DB_USER -p STAGING_DB_NAME < database/rollback/rollback_006_control_monitoring_v1_safe.sql
```

Then restore file backup if code rollback is also needed.
