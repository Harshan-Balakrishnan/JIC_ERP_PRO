"""Static safety checks for the JIC ERP Android WebView wrapper.

These checks do not replace an Android Gradle build or real-device testing.
Run: python tests/verify_wrapper_static.py
"""
from pathlib import Path
import sys

root = Path(__file__).resolve().parents[1]
main = root / "app/src/main/java/com/janushan/erppro/MainActivity.java"
manifest = root / "app/src/main/AndroidManifest.xml"
config = root / "app/src/main/res/xml/network_security_config.xml"
errors = []

for file in (main, manifest, config):
    if not file.is_file() or not file.read_text(encoding="utf-8").strip():
        errors.append(f"Missing or empty required file: {file}")

if not errors:
    source = main.read_text(encoding="utf-8")
    xml = manifest.read_text(encoding="utf-8")
    net = config.read_text(encoding="utf-8")
    checks = {
        "HTTPS URL validation": '"https".equalsIgnoreCase(scheme)' in source,
        "Reject URL user-info": 'uri.getUserInfo() != null' in source,
        "Reject unsafe URL fragments": 'uri.getFragment() != null' in source,
        "Reject query strings that could carry tokens": 'uri.getQuery() != null' in source,
        "Validate DNS hostname labels": 'host.matches(' in source and '[a-z0-9-]{0,61}' in source,
        "Reject non-standard URL ports": 'uri.getPort() != -1 && uri.getPort() != 443' in source,
        "Reject non-web navigation schemes": 'Block intent:, file:, content:, javascript:, data:' in source,
        "Same-host navigation rejects custom ports": 'target.getPort() == -1 || target.getPort() == 443' in source,
        "External navigation leaves ERP WebView": 'Intent.ACTION_VIEW' in source,
        "SSL errors are cancelled": 'handler.cancel();' in source,
        "Mixed content is blocked": 'WebSettings.MIXED_CONTENT_NEVER_ALLOW' in source,
        "Local file access disabled": 'setAllowFileAccess(false)' in source,
        "Third-party cookies disabled": 'setAcceptThirdPartyCookies(webView, false)' in source,
        "File chooser cancellation handled": 'fileCallback.onReceiveValue(null)' in source,
        "Cleartext traffic disabled in manifest": 'android:usesCleartextTraffic="false"' in xml,
        "Network security cleartext disabled": 'cleartextTrafficPermitted="false"' in net,
        "No backup of app data": 'android:allowBackup="false"' in xml,
    }
    for label, ok in checks.items():
        if not ok:
            errors.append(f"Failed check: {label}")

if errors:
    print("FAIL: Android wrapper static checks")
    print("\n".join(f"- {item}" for item in errors))
    sys.exit(1)
print("PASS: Android wrapper static security checks (source-level only).")
