# Database schema recovery — JIC ERP Pro

## Why this exists

The product-management API selects `stock.product_name_ta` and `stock.product_name_si`. If those optional columns have not been added to the current database, the product list can fail even when login works. The login API also writes `users.failed_login_count`; migration `001_security_hardening.sql` is the intended schema migration for that field.

## Safe procedure

1. Stop changes to live business data while preparing the migration.
2. Export a full database backup from phpMyAdmin (select the correct database, choose **Export**, then **Quick** and **SQL**). Save it outside the web root.
3. Confirm the selected database is the ERP database (the local setup has used `pos`, but do not assume the production database has the same name).
4. Run the diagnostic query below in phpMyAdmin's SQL tab.
5. If either product-name column is missing, run `database/migrations/007_product_multilingual_names_idempotent.sql` against that same database. It checks each column before adding it and does not change existing product rows or stock quantities.
6. Verify the columns with the diagnostic query again, then sign in and test product management.
7. Do not run unrelated schema files or the full schema seed against an existing business database.

## Diagnostic query

```sql
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'stock' AND COLUMN_NAME IN ('product_name_ta', 'product_name_si'))
    OR (TABLE_NAME = 'users' AND COLUMN_NAME IN ('failed_login_count', 'password_changed_at', 'force_password_change')))
ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

## Expected result

`stock.product_name_ta` and `stock.product_name_si` should exist as nullable `VARCHAR(180)` columns. The security migration should also have provided the listed user columns used by the authentication code. If a column is missing, review the migration history and backup before running the appropriate migration.

## Important limitations

- This document does not confirm the state of any live database.
- Do not paste database passwords or `.env` contents into support tickets or chat.
- Do not run these migrations on production until a restorable backup exists and the correct database has been positively identified.
- New translation columns do not translate product names automatically; staff must enter Tamil/Sinhala names as needed.
