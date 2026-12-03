# QA Strategy

## Automated checks
- PHP lint all `.php` files before deployment.
- Run `php tests/production_smoke_tests.php` after migrations.
- Add PHPUnit tests around helpers and API service logic as the next QA hardening iteration.

## Required staging test cycles
1. Security endpoint matrix test.
2. Full POS sale/cancel/return regression.
3. Purchase receiving regression.
4. Production completion regression.
5. Payroll generate and post regression.
6. Branch/van transfer and reconciliation regression.
7. Accounting reports reconciliation.
8. Backup/restore test.

## Exit criteria
- No unauthenticated public write endpoint.
- No negative stock after concurrency test.
- Every stock change has a movement ledger row.
- Every financial business event has a balanced journal entry.
- Trial balance total debits equal total credits.
- Owner/manager/cashier/accountant roles can only access allowed screens.
- Backup restore is proven on staging.
