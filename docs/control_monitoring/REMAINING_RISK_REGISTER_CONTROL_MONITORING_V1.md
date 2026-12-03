# Remaining Risk Register — Control & Monitoring Upgrade v1

| Risk | Severity | Status | Control |
|---|---:|---|---|
| Daily closing formula mismatch due to unusual payment practices | High | Must test in staging | UAT with real cash/card/online/refund/expense scenarios |
| Staff do not open shifts before sales | Medium | Expected early operational issue | Sales still work without shift; train cashiers and review unshifted sales |
| Customer phone export misuse | High | Controlled | Owner-only permission, opt-in filter, consent export audit |
| WhatsApp/SMS consent misunderstood as message sending | Medium | Controlled | This upgrade only records consent; no messages are sent |
| Backup alert depends on status logging | Medium | Controlled | Record backup status after backup jobs; still perform restore drill |
| Alert noise from low-stock products | Medium | Controlled | Alert rules can be disabled/thresholds adjusted |
| Existing historical sales not linked to shifts | Low | Accepted | Backward-compatible; new sales link only when shift is open |
| Customer ID type mismatch in old databases | Medium | Must test migration | Apply migration on staging copy first |
| Role permissions not matching business roles | Medium | Must test | Role-by-role UAT required |
| Owner dashboard exposes sensitive data if permission misassigned | High | Controlled | `owner.dashboard` should remain Owner/Super Admin only |

## Readiness scoring

- Before staging validation: **78–82/100** for this upgrade package.
- Best-case after staging migration, smoke tests, UAT and backup/restore pass: **88–91/100** for the upgrade release.

This upgrade must not be deployed live until staging validates all cash, shift, consent, loyalty, alert, audit and regression workflows.
