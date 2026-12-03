# Concurrency Test Plan

## Same-product POS race condition
- Seed one product with stock = 10.
- Fire 20 simultaneous requests selling quantity 1 using different cashier sessions.
- Expected: exactly 10 successful sales and 10 rejected sales; final stock = 0; no negative stock.

## Stock transfer race condition
- Seed factory stock = 100.
- Fire 10 simultaneous transfers of quantity 15 from factory to branches/vans.
- Expected: no transfer after available stock is exhausted; all transfer pairs have transfer_out and transfer_in movements.

## Production completion race condition
- Create two production batches consuming the same raw material.
- Complete both simultaneously.
- Expected: only transactions with enough raw material commit; raw material never negative.

## Payroll duplicate posting
- Generate one payroll run.
- Attempt to post it from two sessions at the same time.
- Expected: one posting succeeds; the other is rejected as already posted.
