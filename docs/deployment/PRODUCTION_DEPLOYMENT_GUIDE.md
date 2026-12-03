# JANUSHAN ERP PRO Production Deployment Guide

## Minimum platform
- PHP 8.1+
- MySQL 8.0+ or MariaDB with support for `ADD COLUMN IF NOT EXISTS`
- HTTPS-enabled web server
- Web root must point to `/public`, not the project root
- Database user must not be `root`

## Deployment order
1. Upload the project outside the public web root.
2. Configure the web server document root to `public/` only.
3. Copy `.env.example` to `.env` and set production values.
4. Create a dedicated MySQL database and least-privilege database user.
5. Restore current production data or import the latest baseline schema.
6. Apply migrations in this order:
   - `database/migrations/001_security_hardening.sql`
   - `database/migrations/002_database_consolidation.sql`
   - `database/migrations/003_inventory_integrity.sql`
   - `database/migrations/004_accounting_double_entry.sql`
   - `database/migrations/005_reporting_views.sql`
7. Run `php tests/production_smoke_tests.php` on staging.
8. Force the owner/admin password change before live use.
9. Enable HTTPS, secure cookies, and production error logging.
10. Run full UAT before real transactions.

## Environment settings
Set these in `.env`:

```env
APP_ENV=production
APP_DEBUG=false
APP_FORCE_HTTPS=true
DB_HOST=127.0.0.1
DB_NAME=pos
DB_USER=janushan_app
DB_PASS=replace-with-strong-password
SESSION_IDLE_TIMEOUT=1800
SESSION_ABSOLUTE_TIMEOUT=28800
LOGIN_MAX_ATTEMPTS=5
LOGIN_DECAY_MINUTES=15
UPLOAD_MAX_BYTES=2097152
```

## Security requirements
- Disable directory listing.
- Do not expose `/storage`, `/database`, `/app`, `/tests`, or `.env` publicly.
- Use HTTPS only.
- Set database backups to encrypted storage.
- Create named user accounts for every cashier, manager, stock keeper, and accountant.
- Do not share the owner account.

## Monitoring
- Monitor PHP error logs.
- Monitor failed login attempts.
- Monitor negative inventory alerts.
- Monitor unbalanced journal entries.
- Monitor daily backup success.
- Monitor disk usage because invoices, exports, and uploads can grow over time.

## Go-live checklist
- All migrations applied successfully.
- Smoke tests pass.
- Trial balance is balanced.
- Opening stock entered and approved.
- Opening cash/bank balances verified.
- Owner, manager, cashier, stock keeper, accountant permissions tested.
- Backup and restore tested.
- HTTPS verified.
- UAT sign-off completed.
