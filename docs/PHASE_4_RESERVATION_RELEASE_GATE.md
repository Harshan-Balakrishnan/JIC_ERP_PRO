# Phase 4 - Transactional reservation and settlement foundation

## Confirmed operating context

Owner confirmed that ERP is already used for real business transactions and website/app share one Firebase project. The live ERP is therefore the authority; do not switch any production settings or run a migration from this branch. Shared Firebase rules must be combined and accepted together in staging, not deployed separately.

## Implemented prototype

The CI-only synthetic reservation engine locks deterministic SKU/location rows inside an InnoDB transaction. Replayed request IDs preserve the original hold and expiry. It snapshots exact LKR minor-unit prices, reserves stock without deducting physical quantity, releases unpaid expired holds idempotently, records a unique exact bank-credit reference, and consumes held stock only once on fulfilment. A paid hold cannot be automatically released; late credit or variance goes to owner reconciliation. A committed event is recorded in the same transaction. The harness tests two concurrent independent PHP processes competing for five items.

This is **not** production inventory, invoicing, delivery fee, discounts, COD, refunds, accounting, payment gateway automation, or a public endpoint. The synthetic schema is deliberately not in the production migration directory; the helper refuses a different database and non-fixture identifiers. No real stock or payments were accessed.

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

The current POS obtains branch/factory stock through a missing-row fallback. Before online reservation, owner must explicitly confirm physical location policy and SKU mapping: never infer branch stock from factory stock. Historic sales, cost of goods, opening balances and stock movements must reconcile. Reservation commit in production must create the ERP sale, movement and accounting records atomically rather than the synthetic ledger. Confirm hold duration, payment/pickup/delivery rules, authorized reviewers, refunds, time zone and actual hosting.

Next steps: verify isolated restored ERP database and non-production Firebase configuration; verify exact SKU/location mappings and opening stock; integrate all stock writers in staging; run concurrent POS/online/transfer/adjustment cases, receipt verification, accounting and rollback. Perform a timed restore and Android device acceptance before owner approval to deploy.
