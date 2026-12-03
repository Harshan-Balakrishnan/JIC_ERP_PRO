# Janushan ERP Pro - Phase 7: Employee Management, Attendance & Payroll

This phase adds HR foundations for Janushan Ice Cream Company.

## Included
- Employee profiles
- Employee code generation
- Department tracking: Factory, Retail Shop, Mobile Van, Office, Management
- Daily attendance with check-in/check-out
- Payroll draft generation
- EPF/ETF-ready payroll fields
- RBAC permissions
- Soft-delete ready schema
- Foreign keys and indexes

## New Pages
- `public/employees.php`
- `public/attendance.php`
- `public/payroll.php`

## New APIs
- `api/employees/create.php`
- `api/employees/list.php`
- `api/attendance/mark.php`
- `api/attendance/list.php`
- `api/payroll/generate.php`
- `api/payroll/list.php`

## Install
Import:
1. `database/schema.sql` for a full fresh install, or
2. `database/schema_phase7_hr_payroll.sql` to upgrade Phase 6.

Use the production login policy from the hardened package; any seeded owner account must change password after migrations.

## Next Recommended Phase
Phase 8: Factory Production Management - raw materials, recipes, production batches, wastage, and finished goods.
