# Cross-channel architecture: ERP-owned API

## Confirmed project context

- The ERP is still being built and is not currently processing live business transactions.
- The website and Android app use different Firebase projects.
- No production database migration, Firebase rules deployment, payment integration or production cutover is approved by this work.

## Authority boundaries

JIC ERP Pro is intended to become the only authority for product identity, ERP SKU and selling status, prices and currency, physical stock by factory/shop/branch/van, order acceptance and fulfilment, POS sales, refunds, payment reconciliation, accounting and business audit events.

The website and Android app are clients. They must not independently decide final prices, reserve stock, mark a payment as verified, or create a second authoritative order record.

The two Firebase projects may remain separate for client-specific authentication, editorial content, media, push notifications and app-only data while those features are migrated. They are not a shared database. Do not deploy a combined rules file to either project, configure cross-project client reads, or copy authoritative stock/order records into both projects.

## Read-only catalogue API

GET /api/public/catalogue.php returns the versioned publication envelope defined by contracts/publication-v1.*:

- mode: erp-preview;
- projection: ERP-generated catalogue v1 with LKR minor-unit prices and a specific physical location;
- bindings.website and bindings.android: explicit owner-maintained mappings from each client product ID to an ERP SKU/location.

The API does not infer product matches from names. It does not expose customer data, supplier costs, internal stock movement history or staff details. It performs a read-only database transaction and never creates orders, changes inventory or records payments.

The endpoint is disabled by default. It requires explicit enablement and an upstream edge-rate-limit readiness flag. Mapping and binding files must be outside the public web root, readable only by the ERP service account, reviewed by the owner and backed up. Use exact approved website origins; never use wildcard CORS. The readiness flag is an operator attestation, not a rate limiter implemented by PHP.

A missing, invalid, stale or unmapped catalogue fails closed. Clients must not substitute old prices or present stale stock as current.

Catalogue availability is based on the physical location balance minus active online-order holds. If active holds exceed the physical balance, publication fails until staff reconcile the discrepancy. Availability is a snapshot, not a reservation; stock and price must be validated again when an order is accepted.

### Direct client preview adapters

Read-only API adapters are now implemented in the website and Android development branches:

- Website: set NEXT_PUBLIC_JIC_ERP_API_PREVIEW=true and NEXT_PUBLIC_JIC_ERP_API_BASE_URL=https://your-staging-erp.example in a staging web build. The ERP replaces name, current LKR price and availability; website editorial/local records supply presentation-only imagery and descriptions.
- Android: build debug with -PUSE_ERP_API_PREVIEW=true -PERP_API_BASE_URL=https://your-staging-erp.example. The app uses local presentation metadata and fetches price/availability from the ERP API.
- Both clients reject insecure or invalid API origins, stale/malformed responses and unmapped products. Both flags are disabled by default.
- Android products are explicitly preview-only and cannot be added to the cart. Its order repository blocks checkout, status changes, receipt submission and payment review while API preview is active.
- Website preview continues to direct customers to phone confirmation. Neither client submits orders or payment requests through this catalogue endpoint.

The Android CI now includes Gradle unit tests and a debug assembly using the demo configuration. The direct API client tests verify HTTPS-only origin handling, response-size limits, publication parsing and non-purchasable preview products.

## Online ordering API: staging foundation only

The following endpoints and the staff Online Orders page are implemented in the ERP development branch:

| Endpoint | Purpose |
|---|---|
| POST /api/public/orders/create.php | Authenticated customer creates an order and reserves exact branch stock |
| GET /api/public/orders/status.php?orderNo=... | Customer retrieves only their own order using the same Firebase project and UID |
| GET /api/orders/list.php | Branch-scoped ERP order queue for authorized staff; rendered in public/online_orders.php\n| POST /api/orders/verify_payment.php | ERP staff records exact bank credit after independently checking the bank account |
| POST /api/orders/fulfil.php | ERP staff posts the paid order into the normal ERP sale, stock movement and journal |
| CLI tools/expire_online_orders.php | Releases only unpaid expired holds; paid orders are never auto-released |

The customer API requires a Firebase ID token. The ERP verifies RS256 signature, key ID, issuer, audience, subject and time claims against Google's Secure Token public certificates. The website and Android project IDs must be distinct, independently allowlisted and channel-bound; a shared project configuration is rejected. The certificate cache is written atomically to avoid readers seeing partial files. No Firebase project is shared or assumed.

### Configuration (all disabled or unset by default)

Set these only in the private server environment after a staging review:

    JIC_PUBLIC_ORDER_API_ENABLED=false
    JIC_PUBLIC_ORDER_EDGE_RATE_LIMIT_CONFIRMED=false
    JIC_PUBLIC_ORDER_ALLOWED_ORIGINS=https://your-approved-website-origin
    JIC_FIREBASE_AUTH_PROJECTS=your-website-project-id,your-android-project-id
    JIC_FIREBASE_WEBSITE_PROJECT_ID=your-website-project-id
    JIC_FIREBASE_ANDROID_PROJECT_ID=your-android-project-id
    JIC_FIREBASE_CERT_CACHE_FILE=/absolute/private/path/firebase-public-certs.json
    JIC_PUBLIC_CATALOGUE_MAPPING_FILE=/absolute/private/path/catalogue-mapping.json
    JIC_PUBLIC_CATALOGUE_BINDINGS_FILE=/absolute/private/path/catalogue-bindings.json
    JIC_PUBLIC_ORDER_BINDINGS_FILE=/absolute/private/path/order-bindings.json
    JIC_ONLINE_ORDER_HOLD_MINUTES=15

The order binding file has this shape; replace every example with owner-approved product IDs and ERP SKUs:

    {
      "website": [
        {"productId":"website-product-id","sku":"ERP-SKU-001"}
      ],
      "android": [
        {"productId":"android-product-id","sku":"ERP-SKU-001"}
      ]
    }

The catalogue mapping file remains the separate location-specific mapping. The requested public location ID must resolve each SKU to one explicit retail branch. Every ordered item must resolve to the same branch. Missing branch inventory is unavailable; the API never falls back to factory stock.

The order API accepts a maximum 64 KB JSON body, 30 cart lines, quantities up to 100 per product, and a configured hold between 5 and 60 minutes. Hold expiry is stored and compared in UTC. Idempotency keys are bound to a canonical request fingerprint, so retries return the original order and cannot create another hold.

### Current operational scope

- Customer collection is enabled in the design only for explicitly mapped active retail branches.
- Factory collection, van stock, delivery, delivery fees, scheduled pickup, discounts, promotions, cash-on-delivery and refunds are not implemented in this order API.
- The customer order currently enters pending_payment and holds stock.
- A staff member must compare the exact credited amount and unique bank reference against the real bank account before marking payment verified. A receipt screenshot is not treated as proof of payment. Repeating the same successful verification request with the same reference and amount returns the existing verified result; a different reference or amount requires owner reconciliation.
- No customer receipt-upload endpoint or bank integration is implemented.
- Fulfilment creates an ERP sale, stock movement and double-entry journal in one database transaction. It requires the accounting schema and configured chart-of-account entries.
- The current accounting helper posts online receipts to the existing generic Cash and Bank control account. Bank-specific subledger mapping and statement reconciliation are still required before live financial use.
- The ERP API currently validates Firebase token signatures and claims, but does not perform Firebase token-revocation checks or Firebase App Check verification. A short-lived trusted identity gateway or server-side revocation check is required before production enablement.
- CORS is not authentication. Configure a real CDN/reverse-proxy rate limit for order creation, status and payment endpoints before setting the edge-rate-limit readiness flag.

Because the above controls and business settings are incomplete, keep JIC_PUBLIC_ORDER_API_ENABLED=false. Do not connect website or Android checkout to these endpoints yet.

## Inventory reservation and POS consistency

Migration 009 creates online order, order item, request-idempotency, payment and event tables, and adds stock-source snapshots to sale items. Apply it only after migrations 001-008 on an isolated, backed-up staging database.

The inventory helper calculates held quantities from non-expired pending-payment orders and paid/preparing/ready orders. Physical stock availability is on-hand minus active holds. POS sales, stock transfers, negative adjustments and physical reconciliations now honour those holds. Transfer, cancellation and return paths use the common stock-row-before-location-row lock order to reduce deadlock risk. If the reservation tables are both absent while online ordering is disabled, legacy POS may continue; a partial reservation schema or an enabled API with missing tables blocks stock operations rather than treating held stock as zero.

POS no longer treats a missing branch balance as permission to sell factory stock. A missing branch balance is zero/unconfigured. New sale items snapshot the exact stock source. Cancellation and returns restore stock only to that recorded source. Historical sales without a reliable source snapshot are blocked from automatic stock restoration and require owner reconciliation; the current branch balance is not used to guess where old stock came from.

Purchases and production additions increase physical stock and do not consume holds. Raw-material production consumption remains a separate inventory domain. All remaining direct SQL writers must be audited before production rollout; any writer that reduces physical stock must use the shared reservation guard and the same lock order.

## Reservation prototype status

The earlier Phase 4 synthetic reservation engine remains CI-only and uses TEST-* fixture identifiers in the dedicated jic_phase2_ci database. It is not connected to production ERP tables or any public endpoint. It is not a substitute for the new ERP order tables or staging concurrency tests.

## Validation and release gates

The ERP workflow lints PHP and runs catalogue, POS idempotency, public catalogue, online-order input validation, Firebase JWT, synthetic stock-hold/reservation tests, and a separate synthetic MySQL integration suite for the actual online-order helper (idempotency replay, oversell prevention, exact bank-credit verification/replay, reference reuse rejection, expiry release, customer UID isolation, held-stock adjustment blocking, missing/partial-schema fail-closed behaviour and two-process reservation concurrency). The integration suite creates and drops only the dedicated jic_online_orders_ci test database.

Before any production enablement:

1. Apply migration 009 to a restored non-production database and validate every schema version.
2. Supply real project IDs, SKU/product bindings, branch mappings, private file permissions and approved origins.
3. Add Firebase revocation and App Check validation, real edge rate limiting and an operational key-cache health check.
4. Confirm branch stock opening balances and all direct stock writers.
5. Add customer payment instructions, evidence upload/review, late-credit reconciliation, cancellation/refund rules and delivery/pickup policy.
6. Configure bank-specific cash-account/subledger mapping and reconcile journals to bank statements.
7. Complete website browser tests, Android device tests, POS-vs-online concurrency tests, payment replay tests, database restore/rollback rehearsal and owner acceptance.
8. Only then consider enabling staging checkout. Production remains a separate explicit approval.
