# Phase 2 - JIC Operations & Trust

## ERP authority
The read-only catalogue export converts approved explicit stock/SKU/location mappings to the v1 contract. Missing branch or van quantities remain unknown; no factory-stock substitution. The example mapping is synthetic. Owner must approve real mappings and run an isolated database restore first. Configure staging credentials privately, execute `php tools/export_catalogue.php --mapping=approved-local-mapping.json --date=YYYY-MM-DD --staging`, then validate output against the contract and compare with actual shop/van stock. The command uses a read-only transaction; it never publishes to Firebase or changes products. The `--staging` flag is a human confirmation, not proof of environment isolation: verify DB connection target.

## Command centre
Owner dashboard now shows recorded advisories for POS request associations, backup record, current factory low-stock list and operational alerts. It does not predict fraud or certify business health. Missing data stays unverified; failed refresh clears figures. Sales-method totals are not cash counted, and the margin is a line-level estimate before discount/expense reconciliation. These signals are a transparent foundation for future read-only AI assistance, not a live AI model or a bank integration.

## Acceptance
Run PHP/Node checks; stage with migration 008, verify actual request/ledger reconciliation, test historic sales and backup restore, check mobile/desktop dashboards and failed/network refresh. The physical stock and bank ledger must reconcile before connecting any live order or payment channel. No new production migrations are executed.

A separate CI service runs the request ledger and catalogue adapter against synthetic MySQL temporary tables. This does not validate the real ERP schema, opening balances, concurrent shop sales, or the live host.
