# JANUSHAN ERP PRO UAT Test Cases

## POS and stock
1. Cashier logs in and completes a cash sale. Expected: invoice created, stock decreases, stock movement created, journal entry balanced.
2. Cashier tries to sell more than available stock. Expected: sale rejected, no stock or accounting change.
3. Manager cancels a sale. Expected: sale marked cancelled, stock restored, reversal journal created, audit log created.
4. Manager processes partial item return. Expected: returned quantity recorded, stock restored only for returned items, reversal journal created.

## Purchase receiving
1. Create purchase order and receive it. Expected: stock increases, stock movement created, supplier/AP journal posted.
2. Try receiving an already received PO. Expected: blocked safely.

## Production
1. Complete a production batch with actual output lower than planned. Expected: raw material consumption uses actual produced quantity, finished goods stock increases, cost per unit recalculated.
2. Try completing a batch with insufficient raw materials. Expected: blocked, no partial data.

## Branch and van stock
1. Transfer stock factory to branch. Expected: factory stock decreases, branch stock increases, two ledger movements.
2. Transfer stock branch to van. Expected: branch stock decreases, van stock increases, two ledger movements.
3. Reconcile branch physical count. Expected: adjustment ledger entries for variances and audit log.

## Accounting
1. Run trial balance after sales, purchases, expenses, payroll, production, and van collections. Expected: total debits equal total credits.
2. Run P&L and Balance Sheet. Expected: no SQL errors and figures reconcile with trial balance.

## Security
1. Call each write endpoint without login. Expected: 401/403.
2. Call each write endpoint without CSRF token. Expected: 403.
3. Login with invalid credentials repeatedly. Expected: rate limit after configured threshold.
4. Enter HTML/script text as product/customer/supplier name. Expected: UI displays escaped text; no script execution.
