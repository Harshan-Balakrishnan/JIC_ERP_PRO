# JANUSHAN ERP PRO Android Wrapper Source

This project is a thin Android WebView shell for the server-hosted JIC ERP. PHP, business rules, permissions and MySQL/MariaDB data remain on the ERP server; the APK does not contain a local copy of the ERP database.

## Build
1. Open `android_wrapper_source` in Android Studio.
2. Use a supported JDK for the Android Gradle Plugin and install Android SDK 35 when prompted.
3. Sync Gradle, then run on a test device or emulator.
4. For distribution, use **Build → Generate Signed Bundle / APK**. Keep the signing keystore and passwords private; the same signing key is required for app updates.

## First launch
Enter the official ERP HTTPS URL supplied by the administrator (for example, `https://erp.example.lk/public/login.php`). Only HTTPS URLs are accepted. The URL must have a valid hostname and cannot contain credentials, query parameters, a fragment, or a custom port.

## Security behaviour
- Cleartext HTTP traffic is disabled at the Android network-security layer.
- HTTPS certificate errors are cancelled; the app does not offer a bypass.
- Mixed content is blocked and Safe Browsing is enabled where supported.
- The ERP host stays inside the WebView. Other HTTP/HTTPS destinations open in an external browser; non-web URL schemes are blocked.
- Third-party cookies are disabled.
- Local file access is disabled. The system file picker can be used for ERP upload controls.
- The app does not cache ERP business records for offline use.

## Static checks
Run `python tests/verify_wrapper_static.py` from this directory. This checks source-level safeguards only; it is not a substitute for compiling, penetration testing, or device testing.

## Important limitations
The wrapper source has not been compiled in this environment because Android SDK/Gradle tooling is unavailable. Test against a staging ERP URL and a real Android device before distribution. The ERP must be deployed over valid HTTPS for production use.
