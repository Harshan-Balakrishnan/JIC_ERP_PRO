# JANUSHAN ERP PRO — Control & Monitoring Upgrade v1

This is a staging-only upgrade package. It adds daily closing, cashier shifts, owner mobile dashboard, alerts, customer consent, loyalty corrections and audit dashboard.

## Apply order on staging

1. Backup staging database and files.
2. Run:

```bash
php tests/static_security_tests.php
php tests/control_monitoring_static_tests.php
```

3. Import:

```text
database/migrations/006_control_monitoring_v1.sql
```

4. Run:

```bash
php tests/production_smoke_tests.php
```

5. Complete UAT:

```text
docs/control_monitoring/UAT_CHECKLIST_CONTROL_MONITORING_V1.md
```

## Rollback

```text
database/rollback/rollback_006_control_monitoring_v1_safe.sql
```

Use rollback only on staging or before live release if UAT fails.
