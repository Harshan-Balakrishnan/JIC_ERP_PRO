# Phase 4 - Transactional reservation and settlement foundation

## Confirmed operating context

The owner confirmed that the ERP is not yet running live and is still being created. The website and Android app use different Firebase projects. This work must therefore remain in development/review branches and synthetic CI environments. Do not assume a live ERP database, a shared Firebase project, or permission to change production settings.

The separate Firebase projects may continue to support their own app authentication, editorial content, media and notifications during the transition. They are not a shared source of truth. Cross-channel catalogue, order, inventory and financial authority is intended to move to the ERP-owned API described in docs/CROSS_CHANNEL_API_ARCHITECTURE.md.

## Implemented prototype

The CI-only synthetic reservation engine locks deterministic SKU/location rows inside an InnoDB transaction. Replayed request IDs preserve the original hold and expiry. It snapshots exact LKR minor-unit prices, reserves stock without deducting physical quantity, releases unpaid expired holds idempotently, records a unique exact bank-credit reference, and consumes held stock only once on fulfilment. A paid hold cannot be automatically released; late credit or variance goes to owner reconciliation. A committed event is recorded in the same transaction. The harness tests two concurrent independent PHP processes competing for five items.

This is not production inventory, invoicing, delivery fee, discounts, COD, refunds, accounting, payment gateway automation, or a public endpoint. The synthetic schema is deliberately not in the production migration directory; the helper refuses a different database and non-fixture identifiers. No real stock or payments were accessed.

## Actual ERP online-order code path (review branch only)

Separate from the CI-only synthetic reservation engine above, this branch also contains an ERP-table-backed pickup order flow:

- Customer create/status endpoints verify Firebase ID tokens against the configured website or Android project. The two configured project IDs must be distinct and both must be allowlisted.
- Order creation resolves explicit client product bindings to ERP SKU and branch, recalculates the exact LKR price on the server, claims an idempotency key, and holds stock against the same branch inventory rows used by POS.
- Staff payment verification requires the exact order total and a unique bank reference after independently checking the real bank account. Replaying the same successful reference/amount returns the existing result.
- Staff fulfilment posts the ERP sale, stock movement and accounting journal in one database transaction. Duplicate fulfilment returns the existing sale.
- This implementation is currently limited to pickup and manual bank transfer. It does not implement customer cancellation/refunds, delivery, cash-on-delivery, promotions/discounts, taxes, card gateways or receipt-image verification.

The new `tests/online_order_integration.php` creates and drops only a dedicated synthetic MySQL database. It exercises the actual online-order helper for exact-price snapshots, request replay, changed-intent rejection, oversell prevention, bank-reference uniqueness, verification replay, expiry release, customer UID isolation and two-process stock reservation concurrency. It does not yet exercise fulfilment against the complete production accounting schema, Firebase token revocation/App Check, or a real staging deployment.

All public order endpoints remain disabled by default. The website and Android direct catalogue API clients are read-only previews and do not call the order endpoints. Do not enable customer traffic until an isolated restored ERP staging database, Firebase project configuration, private SKU/location mappings, upstream rate limits, full accounting/fulfilment tests, recovery rehearsal and owner acceptance are complete.

## Required production design gate

Every source of physical movement must adopt one availability rule (physical minus valid held) and common lock ordering before live online orders are accepted:

| Existing path | Required integration |
|---|---|
| api/pos/create_sale.php | POS checks/deducts unreserved physical stock; preserve idempotency and journals. |
| api/inventory/transfer.php | Transfers cannot move held items; adopt deterministic locking. |
| api/inventory/adjust.php and reconcile.php | Counts, waste, corrections and damage require exception handling if physical stock is below held commitments. |
| api/pos/cancel_sale.php and return_items.php | Use the original recorded stock source, not a current fallback location; reconcile refunds and payment references. |
| api/production/complete_batch.php and api/purchases/receive.php | Add inventory at exact location; do not silently restore availability promised elsewhere. |
| app/helpers/inventory.php | Centralize transactional availability constraints and reconcile direct SQL writers before rollout. |

The current POS obtains branch/factory stock through a missing-row fallback. Before online reservation, the owner must confirm physical location policy and SKU mapping: never infer branch stock from factory stock. Historic sales, cost of goods, opening balances and stock movements must reconcile. Reservation commit in production must create the ERP sale, movement and accounting records atomically rather than use the synthetic ledger. Confirm hold duration, payment/pickup/delivery rules, authorized reviewers, refunds, time zone and actual hosting.

Next steps: verify an isolated restored ERP database and non-production test environment; verify exact SKU/location mappings and opening stock; integrate all stock writers in staging; run concurrent POS/online/transfer/adjustment cases, receipt verification, accounting and rollback. Perform a timed restore and Android device acceptance before owner approval to deploy.
