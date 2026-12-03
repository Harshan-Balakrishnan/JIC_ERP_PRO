JANUSHAN ICE CREAM — JIC ERP PRO REVIEWED PACKAGE

MAIN APPLICATION
- PHP/MySQL ERP source is in this folder: api/, app/, database/, public/, assets/.
- Start with README.md, PROVIDER_HOSTING_PREPARATION_README.txt, and docs/deployment/.
- Review FINAL_PACKAGE_VALIDATION_REPORT.md before making changes.

MOBILE
- Installable PWA assets are part of the main application.
- Editable Android WebView wrapper source is in android_wrapper_source/.
- The wrapper is source only; no compiled or tested APK is included.

IMPORTANT
- This package is a reviewed candidate, not a production certification.
- Back up the current application folder and the existing `pos` database before any change.
- Do not import all schema files into an already populated database.
- If `stock.product_name_ta` / `product_name_si` are missing, back up first and apply the documented idempotent migration on staging before testing product pages.
- Never use `.env.example` as a production `.env`. Set unique production credentials, a least-privilege database user, APP_DEBUG=false, HTTPS, and protected logs.
- Run the database smoke test and complete the UAT checklist against staging before live use.
- Root website and DNS were not changed by this package preparation.
