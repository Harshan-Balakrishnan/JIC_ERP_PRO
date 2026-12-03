# Security Validation Report — Control & Monitoring Upgrade v1

## Security posture
This upgrade is additive and staging-only. It keeps the existing authentication, authorization, CSRF, session timeout, secure-cookie, upload protection, and audit structures intact.

## Validated controls

| Control | Status | Notes |
|---|---:|---|
| Authentication on new pages | Present | All new public pages require login/permission. |
| Authorization on new APIs | Present | New APIs use role permissions. |
| POST enforcement on write endpoints | Present | Closing, shift, alerts, consent, backup status, and phone export writes use POST. |
| CSRF on write endpoints | Present | All new write endpoints call `verify_csrf()`. |
| Owner dashboard restriction | Present | Requires `owner.dashboard`; granted only to Owner/Super Admin by migration. |
| Customer phone export restriction | Present | Requires `customers.export_phone`; exported rows are opt-in only. |
| Approved daily closing lock | Present | No edit endpoint exists; approval endpoint blocks already approved records. |
| Audit records immutable by normal users | Present | Audit dashboard is read-only. No edit/delete endpoint added. |
| Sensitive action tagging | Present | Sale cancellation, refunds, closings, exports, login failures, alerts are tagged. |
| Public write endpoints | Not introduced | Static tests check POST/CSRF patterns. |

## Role controls

| Feature | Allowed roles |
|---|---|
| Daily closing view | Owner, Super Admin, Manager, Accountant |
| Daily closing create | Owner, Super Admin, Manager |
| Daily closing approve | Owner, Super Admin, Manager, Accountant |
| Shift open/close own | Cashier, Manager, Owner/Super Admin |
| Shift review all | Owner, Super Admin, Manager, Accountant |
| Owner dashboard | Owner, Super Admin |
| Alerts view/manage | Owner, Super Admin, Manager; Accountant view |
| Customer consent manage | Owner, Super Admin, Manager |
| Customer phone export | Owner, Super Admin only |
| Audit dashboard | Owner, Super Admin, Manager, Accountant |

## Remaining security risks before staging approval

1. Role assignments must be verified on the real staging database.
2. The root `.htaccess` for cPanel must be updated to route the new pages if clean URLs are used.
3. Customer phone export must be tested with cashier/manager/owner roles.
4. Staff must not share accounts, especially for shifts and closings.
5. Backup status alert is based on recorded backup status; it does not prove the backup file is restorable unless backup drill passes.

## Validation commands

```bash
php tests/static_security_tests.php
php tests/control_monitoring_static_tests.php
php tests/production_smoke_tests.php
```
