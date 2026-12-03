# JANUSHAN ERP PRO — Remaining Risk Register

## Risk summary

The package has been statically hardened and patched, but final commercial production readiness depends on staging validation against a real Janushan ERP database and real user workflows.

| ID | Risk | Severity | Current control | Required closure action |
|---|---|---:|---|---|
| R1 | Migrations may expose data issues in the real database that cannot be seen statically | High | Migrations are ordered and MySQL/MariaDB portability was improved | Restore a real DB copy to staging and run migrations plus smoke tests |
| R2 | Existing live data may contain branch/customer/schema drift from older phase imports | High | Consolidation migration normalizes key columns | Run schema diff and inspect migrated data before go-live |
| R3 | Real stock balances may already be inaccurate before migration | High | Inventory integrity tests check for negative values and invalid returns | Perform physical stock count and reconciliation before live cutover |
| R4 | Accounting opening balances are not verified against Janushan books | High | Double-entry engine and reports are present | Enter verified opening balances and reconcile trial balance |
| R5 | Historical sales/purchases may not have journal entries | Medium | New workflows post journals | Decide whether to back-post history or start accounting from cutover date |
| R6 | Server-specific PHP/MySQL versions may behave differently | Medium | Removed known non-portable SQL syntax from production scripts | Test on chosen MySQL/MariaDB version in staging |
| R7 | Frontend XSS hardening is improved but not penetration-tested | Medium | Escaping helpers and static tests added | Run manual XSS tests on all tables/forms before live |
| R8 | File upload security is improved but not malware-scanned | Medium | MIME, size, image validation, non-public storage, auth, CSRF | Add server-side malware scanning if public internet exposure is high |
| R9 | Automated tests are still smoke/static level, not a full PHPUnit suite | Medium | Smoke/static/workflow/UAT plans included | Add PHPUnit/Codeception regression tests after staging sign-off |
| R10 | Cash/bank account balances require real accountant review | Medium | Journal logic is balanced | Accountant must verify cash, AP, AR, inventory, payroll postings |
| R11 | Concurrent POS stress testing has not been run on the target server | Medium | Row locks and transactions are used | Run concurrent sale tests with repeated same-product sales |
| R12 | Backup/restore is documented but not yet proven on the live host | High | Backup/restore guide exists | Perform a timed restore drill before launch |

## Readiness impact

These risks prevent honest certification above 90/100 until staging and UAT evidence exists. If all closure actions pass, the package can reasonably reach 90–92/100 for controlled commercial deployment.
