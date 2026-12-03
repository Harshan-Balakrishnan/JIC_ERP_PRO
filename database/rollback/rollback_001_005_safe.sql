-- Safe rollback for production hardening pack.
-- This rollback does NOT drop compatibility columns on existing business tables to avoid data loss.
DROP VIEW IF EXISTS vw_trial_balance;
DROP VIEW IF EXISTS vw_van_collection_summary;
DROP VIEW IF EXISTS vw_branch_inventory_value;
DROP VIEW IF EXISTS vw_low_stock_products;
DROP VIEW IF EXISTS vw_current_stock_value;
DROP TABLE IF EXISTS journal_entry_lines;
DROP TABLE IF EXISTS journal_entries;
DROP TABLE IF EXISTS chart_of_accounts;
DROP TABLE IF EXISTS inventory_reconciliation_items;
DROP TABLE IF EXISTS inventory_reconciliations;
DROP TABLE IF EXISTS login_attempts;
