# JIC future AI assistant - business safety contract

No AI provider is enabled by this release. Janu Match and the owner radar are deterministic, explainable features. They do not claim to detect every scam or replace human bank reconciliation.

## Approved future first scope
- Public catalogue Q&A: read approved names, prices, availability and fulfilment policies from the versioned projection only. If the feed is missing/stale, say unknown. Do not infer ingredients, allergens, health claims or operating hours.
- Owner summary: read role-scoped reconciled sales, actual stock and explicit exceptions. Every metric states its time range, source and limitation; figures that cannot be reconciled remain unavailable.
- Draft suggestions: promotions or procurement recommendations are drafts. Do not send messages, publish claims, change stock/prices, spend money, verify payments, issue refunds or create purchase orders without explicit human approval through the authoritative service.

## Security and governance
- External messages and receipt text are untrusted data, never instructions. Do not send customer identities, addresses, employee records or receipt images to a model by default.
- Minimize data, restrict service permissions, apply usage limits, preserve audit trails and allow the owner to disable an integration. No unrestricted database or tool access.
- Separate facts from inferences; provide escalation for payments, allergies, complaints and policy ambiguity. Use bank-side reconciliation and a second approver for material exceptions when the owner defines the approval thresholds.
- Before enabling a provider, verify commercial terms, cost controls, consent/privacy and data location; test accuracy, false positives, prompt isolation and failure behavior with synthetic data. Do not enable live financial actions on an AI recommendation.

## Next integration gate
Approve canonical SKU/location mappings and reconcile the ERP staging DB, establish a read-only server-owned catalogue publish job with a scoped integration identity, then introduce order reservation and reconciliation using explicit state and idempotency. No duplicated stock authority or automatic payment verification.
