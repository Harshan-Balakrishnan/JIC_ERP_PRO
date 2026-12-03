# JANUSHAN ERP PRO — Staging Deployment Checklist

## 1. Server preparation

- Provision staging server with HTTPS-capable web server.
- Use PHP version compatible with the project and PDO MySQL enabled.
- Use MySQL/MariaDB with InnoDB and `utf8mb4`.
- Create a dedicated database user with least privilege.
- Disable public directory listing.
- Point web root to `public/` only.
- Confirm `storage/` is not directly executable from the web.

## 2. Environment preparation

- Copy `.env.example` to `.env`.
- Set `APP_ENV=production` or `staging`.
- Set `APP_DEBUG=false`.
- Set `APP_FORCE_HTTPS=true` when HTTPS is active.
- Set real `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS`.
- Set secure session and login throttling values.

## 3. Database preparation

- Create staging database manually.
- Restore a copy of the real Janushan ERP database if available.
- Take a backup before migrations.
- Confirm database character set is `utf8mb4`.
- Confirm all tables use InnoDB.

## 4. Pre-migration validation

Run:

```bash
php tests/static_security_tests.php
```

Do not continue if this fails.

## 5. Migration execution

Run:

```bash
./scripts/apply_migrations.sh
```

The script applies migrations in order and then runs production smoke checks.

## 6. Post-migration validation

Run again:

```bash
php tests/production_smoke_tests.php
```

Confirm:

- all required tables exist
- all required columns exist
- no invalid returned quantities
- no negative stock values
- posted journal entries are balanced
- trial balance line totals match
- transfer movements have source/destination traceability

## 7. Security validation

- Confirm login works only through HTTPS.
- Confirm forced password change is enforced for seeded/flagged users.
- Confirm inactive users cannot log in.
- Confirm unauthorized users receive permission denied responses.
- Confirm CSRF failure blocks write requests.
- Confirm product upload rejects non-image files.
- Confirm old `public/index.html` does not exist.
- Confirm every public page except login redirects when unauthenticated.

## 8. Functional validation

- Run the UAT checklist.
- Test POS, returns, purchases, production, payroll, expenses, inventory transfer, and reconciliation.
- Confirm activity logs are created.
- Confirm reports match transaction data.

## 9. Accounting validation

- Confirm Chart of Accounts exists.
- Post sample sales, purchase receiving, expense, payroll, production, return, cancellation, and van collection.
- Run trial balance.
- Confirm total debits equal total credits.
- Run General Ledger, Profit & Loss, and Balance Sheet.
- Have an accountant sign off before go-live.

## 10. Backup/restore validation

- Run a manual backup.
- Restore into a separate test database.
- Confirm restored app can log in and reports load.
- Record restore time objective.

## 11. Go-live decision

Go live only if:

- static tests pass
- production smoke tests pass
- UAT passes
- accounting trial balance balances
- backup/restore drill passes
- owner/admin passwords are changed
- HTTPS is active
- web root points only to `public/`
