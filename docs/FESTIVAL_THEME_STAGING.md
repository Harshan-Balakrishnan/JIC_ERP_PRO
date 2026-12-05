# Festival themes: cross-channel staging plan

Status: **review-only owner controls; not cross-channel integrated**. The website has its own scheduled greeting and the Android app has a device-local demo. Neither is an ERP-controlled cross-channel schedule, and no ERP endpoint or production setting is enabled by this document.

## Required shared behavior

- The owner can preview a design, disable it, and schedule a festival using explicitly confirmed Sri Lanka dates. The first date is the confirmed occasion date, and the theme begins seven days before it. The occasion and end dates are inclusive and limited to 31 days; the display period can therefore be up to 38 days. Existing saved schedules must be reviewed before enabling this changed interpretation.
- Optional recurring Halloween (24–31 October) and Christmas (18–25 December) use Asia/Colombo time. A valid custom schedule takes priority; invalid or incomplete scheduled data fails closed.
- Pongal, Sinhala and Tamil New Year, Deepavali and Vesak dates are not guessed. Confirm the applicable year and dates before scheduling.
- Greetings are presentation only. They do not change product prices, offers, availability, orders, payments, accounts, or stock.
- Respect reduced-motion settings. An expired, unavailable, invalid or unapproved publication must fall back to normal branding.

## Integration work still required

1. The review branch provides transactional storage and an owner-only settings screen with CSRF protection, live role checks, preview, and revision conflict handling. The screen is disabled unless JIC_FESTIVAL_ADMIN_ENABLED is explicitly set in an isolated environment. A separately gated, short-lived read-only snapshot is present for isolated staging; enabling it publishes the currently saved schedule, so keep it disabled until access, edge limits and approval are reviewed. Preview readers exist on the website and Android review branches but have not been connected or tested end-to-end. Apply the migration only in isolated staging after backup and review.
2. For isolated staging, configure an exact allowed website origin, a confirmed edge rate limit and HTTPS. In the website development/Vercel preview build, explicitly set NEXT_PUBLIC_ERP_FESTIVAL_URL to the staging feed; production builds do not use this reader. In the Android non-Firebase ERP API preview build, use USE_ERP_API_PREVIEW and the separately supplied ERP_API_BASE_URL. Never reuse production credentials or enable public endpoints without staging validation. Confirm both clients receive the same snapshot, refresh it, and fall back to normal branding on invalid, expired or unavailable data.
3. Build an isolated staging environment with synthetic content and separately scoped identities. Test edits, preview, disable, date boundaries, simultaneous clients, stale data and rollback.
4. Only after staging and owner review, plan the separate production changes. No production deployment, Firebase rule/function update, or configuration change is authorized by this document.

The website and app demos have independent controls until the shared source is implemented; changing one does not update the other.
