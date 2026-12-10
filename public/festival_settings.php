<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/config/env.php';
// This review feature must be explicitly enabled in an isolated environment.
if (!env_bool('JIC_FESTIVAL_ADMIN_ENABLED', false)) {
    http_response_code(404);
    exit('Not found');
}
require_once __DIR__ . '/../app/config/db.php';
require_once __DIR__ . '/../app/middleware/auth.php';
require_once __DIR__ . '/../app/helpers/festival_owner_access.php';
require_once __DIR__ . '/../app/helpers/festival_settings_store.php';
header('Cache-Control: no-store, private');
$user = require_login();
try {
    if (!festival_owner_can_manage($pdo, (int)($user['id'] ?? 0))) {
        http_response_code(403);
        exit('Access denied');
    }
} catch (Throwable $e) {
    error_log('Festival owner access check unavailable.');
    http_response_code(503);
    exit('Festival settings are unavailable.');
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed');
}
$message = '';
$error = '';
$preview = null;
try {
    $current = festival_settings_read($pdo);
} catch (Throwable $e) {
    error_log('Festival settings could not be loaded.');
    http_response_code(503);
    exit('Festival settings are unavailable. Check the staging setup.');
}
$draft = $current['settings'];
if ($method === 'POST') {
    verify_csrf();
    $keys = ['festivalMode', 'festivalAutoFixed', 'festivalTheme', 'festivalStartDate', 'festivalEndDate'];
    $input = [];
    foreach ($keys as $key) {
        $value = $_POST[$key] ?? '';
        $input[$key] = is_string($value) ? $value : '';
    }
    $draft = $input;
    $revision = $_POST['revision'] ?? '';
    $action = $_POST['action'] ?? '';
    try {
        if (!is_string($action) || !in_array($action, ['preview', 'save'], true)) throw new InvalidArgumentException('Choose preview or save.');
        $draft = festival_validate_settings($draft);
        if ($action === 'preview') {
            $preview = $draft['festivalMode'] === 'scheduled' ? $draft['festivalTheme'] : null;
            $message = 'Preview only. No settings were saved.';
        } else {
            if (!is_string($revision) || !preg_match('/^(0|[1-9][0-9]{0,17})$/D', $revision)) throw new InvalidArgumentException('Invalid revision. Reload and try again.');
            $current = festival_settings_save($pdo, $draft, (int)$revision, (int)$user['id']);
            $draft = $current['settings'];
            $message = 'Festival settings saved in this ERP environment.';
        }
    } catch (FestivalRevisionConflict $e) {
        try {
            $current = festival_settings_read($pdo);
            $draft = $current['settings'];
            $error = 'Someone else changed these settings. The latest saved version is shown; review it before saving.';
        } catch (Throwable $e) {
            http_response_code(503);
            exit('Festival settings are unavailable.');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Festival settings operation failed.');
        $error = 'Settings could not be saved. Please try again or check the staging setup.';
    }
}
$names = festival_theme_names();
$selected = static fn(string $actual, string $expected): string => $actual === $expected ? ' selected' : '';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Festival themes — JIC ERP</title>
<link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#f3f6fa;color:#172b46}.festival-card{max-width:760px;margin:2rem auto;padding:clamp(1.25rem,4vw,2.5rem);background:#fff;border-radius:1.25rem;box-shadow:0 12px 40px #142a4b17}.festival-preview{border:1px solid #e8cb8f;background:#fff8e9;border-radius:1rem;padding:1.2rem}.hint{color:#4a5c72}label{font-weight:600}
</style>
</head>
<body><main class="festival-card">
<a href="owner_dashboard.php">← Owner dashboard</a>
<p class="text-uppercase small fw-bold text-primary mt-4 mb-1">Janushan Ice Cream</p>
<h1>Festival themes</h1>
<p class="hint">Prepare a seasonal schedule for review. The theme starts seven days before the festival date and ends after the final date, using Sri Lanka time.</p>
<p class="hint"><strong>Review only:</strong> saving does not yet change the ERP, customer app or website. If the separate review feed is enabled, it reflects the saved setting. Confirm dates for festivals that vary each year.</p>
<?php if ($message !== ''): ?><div class="alert alert-success" role="status"><?=e($message)?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?=e($error)?></div><?php endif; ?>
<form method="post" action="festival_settings.php">
<input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
<input type="hidden" name="revision" value="<?=e((string)$current['revision'])?>">
<div class="mb-3"><label for="mode" class="form-label">Custom festival</label>
<select class="form-select" id="mode" name="festivalMode">
<option value="off"<?=$selected($draft['festivalMode'], 'off')?>>Off</option>
<option value="scheduled"<?=$selected($draft['festivalMode'], 'scheduled')?>>Scheduled</option>
</select></div>
<div class="mb-3"><label for="theme" class="form-label">Festival design</label>
<select class="form-select" id="theme" name="festivalTheme"><option value="">Choose a design</option>
<?php foreach ($names as $key => $name): ?><option value="<?=e($key)?>"<?=$selected($draft['festivalTheme'], $key)?>><?=e($name)?></option><?php endforeach; ?>
</select></div>
<div class="row"><div class="col-sm-6 mb-3"><label for="start" class="form-label">Festival date</label>
<input class="form-control" type="date" id="start" name="festivalStartDate" value="<?=e($draft['festivalStartDate'])?>"></div>
<div class="col-sm-6 mb-3"><label for="end" class="form-label">Final date</label>
<input class="form-control" type="date" id="end" name="festivalEndDate" value="<?=e($draft['festivalEndDate'])?>"></div></div>
<div class="mb-3"><label for="recurring" class="form-label">Recurring Halloween and Christmas</label>
<select class="form-select" id="recurring" name="festivalAutoFixed"><option value=""<?=$selected($draft['festivalAutoFixed'], '')?>>Off</option><option value="on"<?=$selected($draft['festivalAutoFixed'], 'on')?>>On</option></select>
<div class="form-text">Halloween: 24–31 October. Christmas: 18–25 December. A custom schedule takes priority.</div></div>
<div class="d-flex flex-wrap gap-2"><button class="btn btn-outline-primary" type="submit" name="action" value="preview">Preview</button>
<button class="btn btn-primary" type="submit" name="action" value="save">Save settings</button></div>
</form>
<?php if ($preview !== null && isset($names[$preview])): ?><section class="festival-preview mt-4" aria-live="polite"><span class="small">PREVIEW ONLY</span><h2 class="h4 mb-0 mt-2"><?=e($names[$preview])?></h2><p class="mb-0">A seasonal Janushan greeting.</p></section><?php endif; ?>
</main></body></html>
