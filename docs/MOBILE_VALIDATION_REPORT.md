# JANUSHAN ERP PRO Mobile Installable v1 — Validation Report

## Validated deliverable
The server source now includes an installable Progressive Web App layer.

## Security design
- Existing authentication, sessions, permissions, CSRF, inventory and accounting remain server-side.
- The service worker explicitly excludes `/api/` and all `.php` responses from caching.
- No sales, stock, payroll, accounting or customer records are available offline.
- Installation requires a secure HTTPS context in production.

## Included
- Web manifest
- 192px and 512px app icons, including maskable variants
- Apple touch icon
- Safe service worker
- Offline informational page
- Install prompt/UI helper
- Mobile installation page
- Root route support
- PWA static validation test
- Full editable ERP source
- Patch-only package
- Editable Android wrapper source

## Limitation
A compiled APK was not produced because the build environment did not contain the Android SDK or an Android device/emulator. The Android wrapper source is therefore provided as source only and must be built and tested separately.
