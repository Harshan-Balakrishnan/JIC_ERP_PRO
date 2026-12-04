# Phase 1 - ERP foundation

The master business prompt calls for an ERP-owned operational core. This branch adds the canonical catalogue contract and a staged POS request table, not live cross-channel synchronization.

## POS safety

The sale request ID is scoped to the cashier. Claim, sale, inventory ledger, loyalty, accounting, response record and completion commit atomically. A replay of identical intent returns the existing invoice. A changed intent conflicts. The browser keeps the pending request in session storage across reloads, disables edits and requires the same request on uncertain outcomes. Do not close the tab or change cashier while an outcome is unresolved. Owner reconciliation must cover device/tab loss; this does not implement offline selling. Existing POS API clients must supply a UUID request ID.

## Staging rollout (do not run in live production)

1. Backup and restore into isolated staging; verify migration history and schema version.
2. Apply the relevant ordered migrations through 008; never blindly re-import phase schema files.
3. Test PHP lint, normalization, existing smoke tests, and POS UI on the actual host database.
4. Deploy updated POS API and browser asset together to staging. Verify all protected roles, mutation rollback, and shift/accounting/stock reconciliation.
5. Verify retry before and after confirmation, concurrent identical requests, business rejection, mismatch, transaction rollback, reload recovery, and return/reversal workflow. Reconcile one sale, one stock deduction, one journal posting per distinct request.
6. Before release, confirm operational ownership and rollback with owner. Application rollback must consider open requests; retain the request ledger and never drop it during active use.

Remaining: durable device-loss recovery, approved branch stock policy, exact minor-unit accounting conversion across ERP, historical stock and financial reconciliation, and owner-approved SKU mappings. No production database was accessed or modified.
