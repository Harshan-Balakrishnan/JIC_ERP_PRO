# Database Change Report — Control & Monitoring Upgrade v1

## Migration file
`database/migrations/006_control_monitoring_v1.sql`

## Rollback file
`database/rollback/rollback_006_control_monitoring_v1_safe.sql`

## New tables

### `cashier_shifts`
Tracks cashier shift opening/closing, expected cash, actual cash, variance, and review status.

### `daily_closings`
Tracks branch daily closing. Enforces unique branch/date closing through `uq_daily_closing_branch_date`.

### `system_alerts`
Stores operational alerts such as low stock, cash variance, failed login, refund, sale cancellation, large expense, backup not completed, and blocked negative stock attempt.

### `alert_rules`
Stores basic thresholds and enabled/disabled status for alert rules.

### `customer_consent_logs`
Immutable consent history for SMS/WhatsApp/marketing opt-in/opt-out and customer phone export.

### `backup_status_logs`
Records backup success/failure status for alert visibility.

## Modified tables

### `sales`
Adds:
- `shift_id BIGINT NULL`

Purpose: link POS sale to active cashier shift without corrupting historical sales.

### `customers`
Adds:
- `sms_opt_in`
- `whatsapp_opt_in`
- `marketing_opt_in`
- `consent_source`
- `consent_collected_at`
- `consent_collected_by`
- `opt_out_at`
- `opt_out_reason`

Purpose: privacy-safe consent foundation before SMS/WhatsApp promotions. No messages are sent by this upgrade.

### `customer_loyalty_ledger`
Adds:
- `reference_type`
- `reference_id`
- `balance_after`
- `approval_status`
- `approved_by`
- `approved_at`

Purpose: reliable loyalty traceability for sales, returns, cancellations, and manual adjustments.

### `activity_logs`
Adds:
- `module`
- `severity`
- `is_sensitive`

Purpose: searchable audit dashboard and sensitive-action monitoring.

## Data integrity protections

- Duplicate branch/date closing prevented.
- More than one open shift per cashier is flagged by smoke test.
- Approved daily closings are locked because no edit endpoint exists and approval cannot be repeated.
- Customer opt-out clears all marketing opt-in flags.
- POS sales without active shift remain valid for backward compatibility.
- Historical sales are not modified except new future sales can link to shifts.

## Accounting protection
No existing journal logic is changed. Closing reports calculate from sales and expenses only. Trial balance should remain unaffected.

## Inventory protection
No stock ledger schema is changed. Negative stock prevention remains in existing inventory helpers. Alert generation is added when blocked attempts occur.
