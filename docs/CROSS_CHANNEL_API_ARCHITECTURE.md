# Cross-channel architecture: ERP-owned API

## Confirmed project context

- The ERP is still being built and is not currently processing live business transactions.
- The website and Android app use different Firebase projects.
- No production database migration, Firebase rules deployment, payment integration or production cutover is approved by this work.

## Authority boundaries

JIC ERP Pro is intended to become the only authority for product identity, ERP SKU and selling status, prices and currency, physical stock by factory/shop/branch/van, order acceptance and fulfilment, POS sales, refunds, payment reconciliation, accounting and business audit events.

The website and Android app are clients. They must not independently decide final prices, reserve stock, mark a payment as verified, or create a second authoritative order record.

The two Firebase projects may remain separate for client-specific authentication, editorial content, media, push notifications and app-only data while those features are migrated. They are not a shared database. Do not deploy a combined rules file to either project, configure cross-project client reads, or copy authoritative stock/order records into both projects.

## First integration slice: read-only catalogue API

GET /api/public/catalogue.php returns the versioned publication envelope already defined by contracts/publication-v1.*:

- mode: erp-preview;
- projection: ERP-generated catalogue v1 with LKR minor-unit prices and a specific physical location;
- bindings.website and bindings.android: explicit owner-maintained mappings from each client product ID to an ERP SKU/location.

The API does not infer product matches from names. It does not expose customer data, supplier costs, internal stock movement history or staff details. It performs a read-only database transaction and never creates orders, changes inventory or records payments.

The endpoint is disabled by default. It also requires an explicit edge-rate-limit readiness flag. Before enabling it on staging, configure all of the following in the server environment:

    JIC_PUBLIC_CATALOGUE_ENABLED=false
    JIC_PUBLIC_CATALOGUE_EDGE_RATE_LIMIT_CONFIRMED=false
    JIC_PUBLIC_CATALOGUE_MAPPING_FILE=/absolute/private/path/catalogue-mapping.json
    JIC_PUBLIC_CATALOGUE_BINDINGS_FILE=/absolute/private/path/publication-bindings.json
    JIC_PUBLIC_CATALOGUE_ALLOWED_ORIGINS=https://your-approved-website-origin

The mapping and binding files must be outside the public web root, readable only by the ERP service account, reviewed by the owner, and backed up. Replace the example website origin with the exact approved origin; do not use a wildcard. Configure an upstream CDN/reverse-proxy rate limit before setting the readiness flag to true. The flag is an operator attestation, not a rate limiter implemented by PHP.

The API returns 503 until both enablement and edge-rate-limit readiness are true. A missing, invalid, stale or unmapped catalogue fails closed. Clients must not substitute old prices or present stale stock as current.

## Order and payment integration: deliberately not enabled

The read-only catalogue endpoint is not an order API. The current Android Firebase Functions order flow remains a separate legacy implementation and must not be treated as ERP-confirmed stock or payment.

Before online orders can be accepted, implement an ERP-owned transactional reservation/order endpoint with verified customer identity from each app's own approved identity provider; server-side SKU, location, price, promotion and delivery calculation; idempotency keys bound to a canonical request fingerprint; row-locked stock holds shared with POS, transfers, adjustments, production and receiving; an explicit order state machine and expiry/release policy; staff-side bank reconciliation based on actual bank-side evidence; and atomic ERP sale, stock ledger, accounting and audit writes.

Do not trust a client-supplied UID, amount, price, stock quantity, bank reference or paymentStatus. Because the website and Android app use separate Firebase projects, the future API must verify tokens against an explicit allowlist of project issuers/audiences, or use a dedicated trusted identity gateway. Do not assume a Firebase token from one project is valid in the other.

Until that identity and order boundary exists, keep the legacy checkout blocked in any ERP-preview staging environment. Cash-on-delivery is still an order and must not bypass stock reservation or idempotency.

## Reservation prototype status

The Phase 4 reservation engine in this PR is synthetic CI code only. It uses TEST-* fixture identifiers and the dedicated jic_phase2_ci database. It is not connected to ERP production tables or any public endpoint. Its concurrency tests are useful design evidence, not proof that existing POS, transfers, adjustments, returns, production and receiving all respect held stock.

## Validation

Run:

    php tests/public_catalogue_unit.php

The GitHub Actions workflow also lints PHP and runs the existing catalogue, POS-idempotency and synthetic MySQL checks. These checks do not replace a restored staging database, real hosting/CORS/rate-limit tests, cross-channel browser/device tests or owner acceptance.
