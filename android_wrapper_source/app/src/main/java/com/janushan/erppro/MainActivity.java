package com.janushan.erppro;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.SharedPreferences;
import android.graphics.Color;
import android.graphics.Bitmap;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.SslErrorHandler;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.net.http.SslError;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import java.util.Locale;

/**
 * Thin Android shell for the server-hosted JIC ERP. Business rules and data remain server-side.
 * The app accepts HTTPS URLs only and keeps navigation on the configured ERP host inside WebView.
 */
public class MainActivity extends Activity {
    private static final int FILE_CHOOSER_REQUEST = 9042;
    private static final String PREFS = "jic_erp_mobile";
    private static final String KEY_URL = "erp_url";
    private static final int JIC_NAVY = Color.rgb(11, 46, 79);
    private static final int JIC_BLUE = Color.rgb(0, 0, 139);

    private WebView webView;
    private ProgressBar progress;
    private ValueCallback<Uri[]> fileCallback;
    private TextView statusText;
    private String configuredHost;
    private boolean pageLoadFailed;

    @Override
    public void onCreate(Bundle state) {
        super.onCreate(state);
        String savedUrl = preferences().getString(KEY_URL, "");
        String safeUrl = validateHttpsUrl(savedUrl);
        if (safeUrl == null) {
            preferences().edit().remove(KEY_URL).apply();
            showSetup(savedUrl);
            return;
        }
        showWeb(safeUrl, state);
    }

    private SharedPreferences preferences() {
        return getSharedPreferences(PREFS, MODE_PRIVATE);
    }

    /** Returns a normalized HTTPS URL or null when the input is not a safe server URL. */
    private String validateHttpsUrl(String raw) {
        if (raw == null) return null;
        String value = raw.trim();
        if (value.isEmpty() || value.length() > 2048) return null;
        Uri uri;
        try {
            uri = Uri.parse(value);
        } catch (Exception ignored) {
            return null;
        }
        String scheme = uri.getScheme();
        String host = uri.getHost();
        if (scheme == null || !"https".equalsIgnoreCase(scheme) || host == null || host.trim().isEmpty()) return null;
        if (uri.getUserInfo() != null || uri.getFragment() != null || uri.getQuery() != null) return null;
        if (uri.getPort() != -1 && uri.getPort() != 443) return null;
        // Require a syntactically valid DNS hostname; reject malformed label boundaries.
        if (!host.matches("(?i)^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*$")) return null;
        String encodedPath = uri.getEncodedPath();
        if (encodedPath == null || encodedPath.isEmpty()) encodedPath = "/";
        Uri.Builder builder = new Uri.Builder().scheme("https").encodedAuthority(host.toLowerCase(Locale.ROOT));
        if (uri.getPort() == 443) builder.encodedAuthority(host.toLowerCase(Locale.ROOT) + ":443");
        builder.encodedPath(encodedPath);
        return builder.build().toString();
    }

    private void showSetup(String previousValue) {
        webView = null;
        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setPadding(dp(24), dp(32), dp(24), dp(24));
        root.setGravity(Gravity.CENTER_HORIZONTAL);
        root.setBackgroundColor(Color.WHITE);

        TextView brand = new TextView(this);
        brand.setText("JANUSHAN ICE CREAM");
        brand.setTextColor(JIC_BLUE);
        brand.setTextSize(13);
        brand.setLetterSpacing(0.08f);
        brand.setGravity(Gravity.CENTER);

        TextView title = new TextView(this);
        title.setText("JIC ERP PRO");
        title.setTextColor(JIC_NAVY);
        title.setTextSize(28);
        title.setTypeface(null, android.graphics.Typeface.BOLD);
        title.setGravity(Gravity.CENTER);
        title.setPadding(0, dp(8), 0, dp(8));

        TextView note = new TextView(this);
        note.setText("Connect to your authorised ERP server using a secure HTTPS address. Your business data stays on the server.");
        note.setTextColor(Color.rgb(70, 78, 88));
        note.setTextSize(15);
        note.setGravity(Gravity.CENTER);
        note.setPadding(0, dp(12), 0, dp(20));

        EditText input = new EditText(this);
        input.setSingleLine(true);
        input.setTextSize(15);
        input.setInputType(android.text.InputType.TYPE_CLASS_TEXT | android.text.InputType.TYPE_TEXT_VARIATION_URI);
        input.setHint("https://erp.yourdomain.lk/public/login.php");
        if (previousValue != null && previousValue.startsWith("https://")) input.setText(previousValue);
        input.setSelectAllOnFocus(true);
        input.setContentDescription("Secure ERP server address");

        Button connect = new Button(this);
        connect.setText("Connect Securely");
        connect.setAllCaps(false);
        connect.setTextSize(16);
        connect.setOnClickListener(v -> {
            String safeUrl = validateHttpsUrl(input.getText().toString());
            if (safeUrl == null) {
                input.setError("Enter a valid HTTPS address without credentials or a custom port.");
                Toast.makeText(this, "Only valid HTTPS ERP addresses are allowed.", Toast.LENGTH_LONG).show();
                return;
            }
            preferences().edit().putString(KEY_URL, safeUrl).apply();
            showWeb(safeUrl, null);
        });

        TextView safety = new TextView(this);
        safety.setText("Security: HTTP-only connections are blocked. Use only the official ERP address supplied by your administrator.");
        safety.setTextColor(Color.DKGRAY);
        safety.setTextSize(12);
        safety.setPadding(0, dp(20), 0, 0);
        safety.setGravity(Gravity.CENTER);

        root.addView(brand, fullWidth());
        root.addView(title, fullWidth());
        root.addView(note, fullWidth());
        root.addView(input, fullWidth());
        root.addView(connect, fullWidth());
        root.addView(safety, fullWidth());
        setContentView(root);
    }

    private void showWeb(String url, Bundle savedState) {
        Uri parsed = Uri.parse(url);
        configuredHost = parsed.getHost() == null ? "" : parsed.getHost().toLowerCase(Locale.ROOT);

        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setBackgroundColor(Color.WHITE);

        LinearLayout toolbar = new LinearLayout(this);
        toolbar.setOrientation(LinearLayout.HORIZONTAL);
        toolbar.setGravity(Gravity.CENTER_VERTICAL);
        toolbar.setPadding(dp(8), dp(4), dp(8), dp(4));
        toolbar.setBackgroundColor(JIC_NAVY);

        TextView title = new TextView(this);
        title.setText("JIC ERP PRO");
        title.setTextColor(Color.WHITE);
        title.setTextSize(16);
        title.setTypeface(null, android.graphics.Typeface.BOLD);
        title.setGravity(Gravity.CENTER_VERTICAL);
        toolbar.addView(title, new LinearLayout.LayoutParams(0, dp(48), 1));

        Button reload = toolbarButton("Reload");
        Button settings = toolbarButton("Server");
        toolbar.addView(reload);
        toolbar.addView(settings);

        progress = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        progress.setMax(100);
        progress.setProgress(0);
        progress.setVisibility(View.VISIBLE);

        statusText = new TextView(this);
        statusText.setTextColor(Color.rgb(80, 80, 80));
        statusText.setTextSize(13);
        statusText.setGravity(Gravity.CENTER);
        statusText.setPadding(dp(12), dp(8), dp(12), dp(8));
        statusText.setVisibility(View.GONE);

        webView = new WebView(this);
        WebSettings webSettings = webView.getSettings();
        webSettings.setJavaScriptEnabled(true); // Required by the existing ERP UI.
        webSettings.setDomStorageEnabled(true);
        webSettings.setAllowFileAccess(false);
        webSettings.setAllowContentAccess(true); // Required for user-selected upload content URIs.
        webSettings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        webSettings.setSupportMultipleWindows(false);
        webSettings.setJavaScriptCanOpenWindowsAutomatically(false);
        webSettings.setMediaPlaybackRequiresUserGesture(true);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) webSettings.setSafeBrowsingEnabled(true);

        CookieManager cookies = CookieManager.getInstance();
        cookies.setAcceptCookie(true);
        cookies.setAcceptThirdPartyCookies(webView, false);

        webView.setWebViewClient(new WebViewClient() {
            @Override
            public void onPageStarted(WebView view, String url, Bitmap favicon) {
                super.onPageStarted(view, url, favicon);
                pageLoadFailed = false;
                statusText.setVisibility(View.GONE);
            }

            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                return handleNavigation(request.getUrl());
            }

            @Override
            public boolean shouldOverrideUrlLoading(WebView view, String target) {
                return handleNavigation(Uri.parse(target));
            }

            @Override
            public void onReceivedSslError(WebView view, SslErrorHandler handler, SslError error) {
                // Never bypass certificate errors; cancelling is the secure default.
                handler.cancel();
                pageLoadFailed = true;
                statusText.setText("Secure connection failed. Check the server certificate and try again.");
                statusText.setVisibility(View.VISIBLE);
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame()) {
                    pageLoadFailed = true;
                    statusText.setText("Could not load the ERP. Check your internet connection and try Reload.");
                    statusText.setVisibility(View.VISIBLE);
                }
            }

            @Override
            public void onPageFinished(WebView view, String finishedUrl) {
                super.onPageFinished(view, finishedUrl);
                if (!pageLoadFailed && statusText != null) statusText.setVisibility(View.GONE);
            }
        });

        webView.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onProgressChanged(WebView view, int value) {
                progress.setProgress(value);
                progress.setVisibility(value < 100 ? View.VISIBLE : View.GONE);
            }

            @Override
            public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
                if (fileCallback != null) fileCallback.onReceiveValue(null);
                fileCallback = callback;
                try {
                    Intent chooser = params.createIntent();
                    startActivityForResult(chooser, FILE_CHOOSER_REQUEST);
                    return true;
                } catch (ActivityNotFoundException | SecurityException ex) {
                    fileCallback = null;
                    callback.onReceiveValue(null);
                    Toast.makeText(MainActivity.this, "No compatible file picker is available.", Toast.LENGTH_LONG).show();
                    return true;
                }
            }
        });

        reload.setOnClickListener(v -> {
            statusText.setVisibility(View.GONE);
            if (webView != null) webView.reload();
        });
        settings.setOnClickListener(v -> new AlertDialog.Builder(this)
                .setTitle("Change ERP server")
                .setMessage("This clears this app's ERP cookies and returns to server setup. It does not delete business data on the server.")
                .setPositiveButton("Continue", (dialog, which) -> {
                    if (fileCallback != null) { fileCallback.onReceiveValue(null); fileCallback = null; }
                    CookieManager.getInstance().removeAllCookies(null);
                    CookieManager.getInstance().flush();
                    preferences().edit().remove(KEY_URL).apply();
                    if (webView != null) { webView.stopLoading(); webView.destroy(); webView = null; }
                    showSetup("");
                })
                .setNegativeButton("Cancel", null).show());

        root.addView(toolbar);
        root.addView(progress, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(3)));
        root.addView(statusText, fullWidth());
        root.addView(webView, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));
        setContentView(root);

        if (savedState != null && webView.restoreState(savedState) != null) {
            // The saved WebView history was restored; otherwise load the configured ERP URL below.
        } else {
            webView.loadUrl(url);
        }
    }

    private boolean handleNavigation(Uri target) {
        if (target == null) return true;
        String scheme = target.getScheme();
        if (scheme == null) return true;
        if (!"https".equalsIgnoreCase(scheme) && !"http".equalsIgnoreCase(scheme)) {
            // Block intent:, file:, content:, javascript:, data:, and other non-web schemes.
            return true;
        }
        String host = target.getHost();
        if ("https".equalsIgnoreCase(scheme) && host != null && host.equalsIgnoreCase(configuredHost)
                && target.getUserInfo() == null && (target.getPort() == -1 || target.getPort() == 443)) {
            return false;
        }
        // Do not let untrusted or insecure destinations take over the ERP WebView.
        try {
            Intent external = new Intent(Intent.ACTION_VIEW, target);
            startActivity(external);
        } catch (ActivityNotFoundException | SecurityException ex) {
            Toast.makeText(this, "No browser is available to open that link.", Toast.LENGTH_SHORT).show();
        }
        return true;
    }

    private Button toolbarButton(String label) {
        Button button = new Button(this);
        button.setText(label);
        button.setAllCaps(false);
        button.setTextSize(12);
        return button;
    }

    private LinearLayout.LayoutParams fullWidth() {
        return new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
    }

    private int dp(int value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        if (webView != null) webView.saveState(outState);
        super.onSaveInstanceState(outState);
    }

    @Override
    public void onBackPressed() {
        if (webView != null && webView.canGoBack()) webView.goBack();
        else super.onBackPressed();
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode == FILE_CHOOSER_REQUEST && fileCallback != null) {
            fileCallback.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(resultCode, data));
            fileCallback = null;
        }
    }

    @Override
    protected void onDestroy() {
        if (fileCallback != null) {
            fileCallback.onReceiveValue(null);
            fileCallback = null;
        }
        if (webView != null) {
            webView.stopLoading();
            webView.setWebChromeClient(null);
            webView.setWebViewClient(null);
            webView.destroy();
            webView = null;
        }
        super.onDestroy();
    }
}
