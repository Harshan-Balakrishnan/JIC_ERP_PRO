# JANUSHAN ERP PRO — UAT Checklist for 90+ Release Candidate

## Roles to test

- Owner
- Manager
- Cashier
- Stock Keeper
- Accountant/Finance user
- Production user
- Payroll/HR user

## Authentication and security

- Login with valid user.
- Login with wrong password repeatedly and confirm rate limiting.
- Confirm seeded/flagged owner must change password.
- Confirm inactive user cannot log in.
- Confirm cashier cannot access accounting/admin APIs.
- Confirm CSRF failure blocks write endpoints.
- Confirm logout works.
- Confirm session expires after configured timeout.

## POS sale workflow

- Sell one product from factory/global stock.
- Sell one product from branch inventory.
- Attempt to sell more than available stock.
- Confirm sale creates invoice, sale items, stock movement, audit log, and accounting journal.
- Confirm customer loyalty updates when customer is selected.
- Confirm cash, card, online, partial, and credit sale handling.

## Sale cancellation workflow

- Cancel a completed sale.
- Confirm stock is restored to the correct location.
- Confirm sale status changes.
- Confirm accounting reversal journal is balanced.
- Confirm audit log is created.
- Confirm cancelled sale no longer inflates daily sales report.

## Item return/refund workflow

- Return one item from a multi-item sale.
- Confirm only returned item quantity is restored.
- Confirm `returned_qty` updates.
- Confirm sale remains active if partially returned.
- Return all remaining items and confirm sale becomes returned/refunded.
- Confirm returned amount appears in reports.
- Confirm accounting reversal journal is balanced.

## Purchase receiving workflow

- Create supplier.
- Create purchase order with unpaid balance.
- Receive purchase.
- Confirm stock increases in correct factory/branch location.
- Confirm cost price updates.
- Confirm supplier payable/cash split is correct.
- Confirm journal entry balances.

## Production workflow

- Create raw material and recipe.
- Create production batch.
- Complete production with actual produced quantity.
- Confirm raw material stock decreases.
- Confirm finished goods stock increases in correct location.
- Confirm production material usage is recorded.
- Confirm production accounting posts raw material, labour accrual, overhead accrual, and finished goods inventory.

## Inventory adjustment workflow

- Perform stock-in adjustment.
- Perform stock-out adjustment.
- Perform damage/expired adjustment.
- Perform correction.
- Confirm no negative stock is allowed.
- Confirm stock movements and audit logs are created.

## Inventory transfer workflow

- Transfer stock from factory to branch.
- Transfer stock from branch to branch where applicable.
- Transfer stock to/from van where applicable.
- Confirm source decreases and destination increases exactly once.
- Confirm transfer movements contain source and destination location traceability.

## Inventory reconciliation workflow

- Reconcile factory stock.
- Reconcile branch stock.
- Reconcile van stock.
- Confirm reconciliation record, items, stock movement, and audit log are created.
- Confirm no double counting.

## Expenses workflow

- Record cash expense.
- Record credit expense.
- Confirm cash expense credits cash/bank.
- Confirm credit expense credits payable.
- Confirm finance transaction and journal entry are created.

## Payroll workflow

- Generate payroll.
- Post payroll accounting.
- Confirm payroll cannot be double-posted.
- Confirm payroll journal balances.

## Accounting reports

- Trial Balance: total debit equals total credit.
- General Ledger: running balance makes sense per account.
- Profit & Loss: sales, COGS, expenses, and net profit are reasonable.
- Balance Sheet: assets equal liabilities plus equity including retained profit.
- Confirm reports are filtered by date correctly.

## Reporting/export

- Export sales report.
- Export inventory report.
- Export accounting report.
- Export payroll report.
- Export production report.
- Export branch report.
- Export van report.
- Print report and save as PDF from browser.
- Confirm CSV opens in Excel/LibreOffice.

## Owner remote monitoring

- Owner logs in from external network over HTTPS.
- Dashboard loads KPIs.
- Owner can view sales, inventory, production, accounting, and reports according to permissions.
- Unauthorized modules remain blocked.

## UAT sign-off

Go-live should be approved only after all critical workflows pass and any failed test is documented, fixed, and retested.
