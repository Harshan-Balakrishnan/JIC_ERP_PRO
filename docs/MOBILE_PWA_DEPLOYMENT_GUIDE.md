# JANUSHAN ERP PRO Mobile PWA Deployment

## Purpose
This upgrade makes the existing HTTPS ERP installable from a phone browser. It does not duplicate the database or run PHP/MySQL on the phone. The installed app connects to the existing ERP server.

## Safety model
- No API response, PHP page, or authenticated business record is cached.
- Offline mode is read-only informational; transactions require a live server connection.
- Existing authentication, permissions, CSRF, sessions and audit controls remain server-side.

## Staging deployment
1. Back up staging files and database.
2. Copy the PWA-enabled source or apply the patch files.
3. Confirm `manifest.webmanifest`, `service-worker.js`, `offline.html`, `assets/js/pwa.js`, and icons exist.
4. Update root `.htaccess` using the included version.
5. Run:
   - `php tests/static_security_tests.php`
   - `php tests/control_monitoring_static_tests.php`
   - `php tests/pwa_static_tests.php`
   - `php tests/production_smoke_tests.php`
6. Open the staging ERP over HTTPS.
7. In Chrome/Edge, use Install app. On iOS Safari, use Share → Add to Home Screen.
8. Test login, POS, return, purchase, production, payroll, closing, owner dashboard and logout from the installed app.

## Production release
Only copy to live after staging UAT. Service workers can retain old static assets briefly; after deployment, open the app while online and reload once.
