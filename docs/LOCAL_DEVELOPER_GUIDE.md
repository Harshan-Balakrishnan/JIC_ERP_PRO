# JANUSHAN ERP PRO — Local Developer Guide

## Editable source

The complete PHP/MySQL source remains editable after installation. The default location is:

```text
C:\xampp\htdocs\janushan_erp_pro
```

## Safe improvement workflow

1. Run `Backup_Local_ERP.bat`.
2. Make changes in a separate Git branch or copied development folder.
3. Never edit the cloud/live ERP first.
4. Add database changes as numbered migration SQL files.
5. Run `Run_Diagnostics.bat` after every change.
6. Test POS, inventory, accounting, production, payroll, branch, van, closing, alerts, consent and loyalty workflows before deployment.

## Important files

- `.env` — local database/environment settings; do not publish.
- `app/` — configuration, middleware and shared helpers.
- `api/` — authenticated JSON endpoints.
- `public/` — user-facing pages and assets.
- `database/migrations/` — ordered database changes.
- `tests/` — static security and smoke tests.
- `storage/` — logs and product uploads.

## Diagnostics

Double-click:

```text
Run_Diagnostics.bat
```

All three tests must pass before moving code to staging.
