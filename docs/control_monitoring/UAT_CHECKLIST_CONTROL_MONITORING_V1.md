# UAT Checklist — Control & Monitoring Upgrade v1

## Before UAT
- [ ] Backup staging database.
- [ ] Apply `006_control_monitoring_v1.sql`.
- [ ] Run `php tests/static_security_tests.php`.
- [ ] Run `php tests/control_monitoring_static_tests.php`.
- [ ] Run `php tests/production_smoke_tests.php`.

## 1. Daily Closing UAT
- [ ] Create one cash POS sale.
- [ ] Create one card POS sale.
- [ ] Create one online POS sale.
- [ ] Create one expense.
- [ ] Create one refund/return.
- [ ] Open `daily_closing.php`.
- [ ] Calculate expected cash.
- [ ] Confirm expected cash = opening cash + cash sales - expenses - refunds.
- [ ] Create daily closing.
- [ ] Try creating same branch/date closing again; must fail.
- [ ] Approve closing as owner/manager/accountant.
- [ ] Try approving approved record again; must fail/lock.
- [ ] Confirm alert appears if cash variance exceeds threshold.

## 2. Cashier Shift UAT
- [ ] Login as cashier.
- [ ] Open shift with opening cash.
- [ ] Confirm cashier cannot open second active shift.
- [ ] Complete POS sale.
- [ ] Confirm `sales.shift_id` is populated.
- [ ] Close own shift.
- [ ] Confirm expected cash and variance.
- [ ] Confirm cashier cannot close another cashier's shift.
- [ ] Confirm manager/owner can review all shifts.

## 3. Owner Dashboard UAT
- [ ] Login as owner.
- [ ] Open `owner_dashboard.php` from mobile browser.
- [ ] Confirm today sales match daily sales report.
- [ ] Confirm cash/card/online split.
- [ ] Confirm branch sales.
- [ ] Confirm van sales.
- [ ] Confirm refunds/cancellations.
- [ ] Confirm today expenses.
- [ ] Confirm low stock list.
- [ ] Confirm estimated gross margin display.
- [ ] Login as cashier and confirm dashboard is blocked.

## 4. Alerts Engine UAT
- [ ] Generate low-stock alerts from Alerts page.
- [ ] Record backup success.
- [ ] Record backup failure and confirm alert/audit visibility.
- [ ] Create large expense above threshold and confirm alert.
- [ ] Cancel sale and confirm sale cancellation alert.
- [ ] Process return/refund and confirm refund alert.
- [ ] Trigger failed login and confirm failed-login alert.
- [ ] Attempt invalid stock operation and confirm blocked-stock alert.
- [ ] Acknowledge alert.
- [ ] Resolve alert.

## 5. Customer Consent UAT
- [ ] Create customer without consent.
- [ ] Confirm customer is not eligible for phone export.
- [ ] Create customer with SMS/WhatsApp/marketing opt-in.
- [ ] Confirm consent log is created.
- [ ] Update consent.
- [ ] Opt customer out.
- [ ] Confirm all opt-in flags become zero.
- [ ] Confirm opted-out customer is excluded from phone export.
- [ ] Confirm cashier cannot export phone numbers.
- [ ] Confirm owner can export only opted-in numbers.

## 6. Loyalty Correction UAT
- [ ] Complete sale with customer.
- [ ] Confirm points earned.
- [ ] Return part of sale.
- [ ] Confirm points reversal.
- [ ] Cancel sale.
- [ ] Confirm points reversal.
- [ ] Login as cashier and try manual adjustment; must be blocked.
- [ ] Login as manager/owner and manually adjust points; must be audited.

## 7. Audit Dashboard UAT
- [ ] Open `audit_dashboard.php` as owner.
- [ ] Filter by sales.
- [ ] Filter by inventory.
- [ ] Filter by closing.
- [ ] Filter by security.
- [ ] Filter by warning/critical severity.
- [ ] Confirm sale cancellations, refunds, stock adjustments, login failures, closing approvals, and phone exports are visible as sensitive actions.
- [ ] Confirm cashier cannot access audit dashboard.

## 8. Regression UAT
- [ ] POS sale still works.
- [ ] Sale cancellation still restores stock.
- [ ] Item return still restores correct stock.
- [ ] Purchase receiving still works.
- [ ] Production completion still works.
- [ ] Payroll posting still works.
- [ ] Expense posting still works.
- [ ] Trial balance still balances.
- [ ] Inventory remains non-negative.
- [ ] Reports still export.
- [ ] Backup/restore drill passes.
