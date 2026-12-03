# JANUSHAN ERP PRO — Workflow Integrity Test Plan

This file defines the production workflow tests that should be automated after staging sign-off. The current package includes static tests and smoke tests; these workflow tests require a seeded staging database.

## Required automated workflow tests

1. POS sale deducts correct stock location and posts balanced journal.
2. POS sale fails safely when stock is insufficient.
3. Sale cancellation restores stock once and posts reversal journal.
4. Partial return updates returned quantity and returned amount without closing entire invoice.
5. Full return closes invoice as returned/refunded.
6. Purchase receive increases stock and splits cash/AP accounting correctly.
7. Production completion consumes raw material and increases finished goods based on actual output.
8. Inventory transfer decreases source and increases destination exactly once.
9. Inventory reconciliation creates stock movement and reconciliation item rows.
10. Cash expense credits cash/bank; credit expense credits payable.
11. Payroll posting cannot run twice and creates balanced journal.
12. Trial balance remains balanced after all tests.
13. All write endpoints reject missing/invalid CSRF token.
14. Unauthorized role is blocked from accounting, payroll, branch/van, and product write APIs.

## Concurrency tests

1. Two cashiers attempt to sell the final unit of the same product.
2. Simultaneous purchase receive and POS sale on the same product.
3. Simultaneous stock transfer and adjustment on the same product/location.
4. Concurrent customer creation to verify code generation.
5. Concurrent supplier and employee creation to verify code generation.

## Acceptance standard

No workflow test may leave inventory negative, create an unbalanced journal, create duplicate codes, or partially commit data after an exception.
