<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

/** Strict base64url decoder for compact JWT segments. */
function firebase_b64url_decode(string $value): string {
    if ($value === '' || !preg_match('/^[A-Za-z0-9_-]+$/D', $value)) {
        throw new RuntimeException('Invalid identity token encoding.');
    }
    $padded = strtr($value, '-_', '+/');
    $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
    $decoded = base64_decode($padded, true);
    if ($decoded === false) throw new RuntimeException('Invalid identity token encoding.');
    return $decoded;
}

function firebase_project_id_is_valid(string $project): bool {
    return preg_match('/^[a-z0-9](?:[a-z0-9-]{4,28})[a-z0-9]$/D', $project) === 1;
}

function firebase_allowed_project_ids(): array {
    $raw = env_value('JIC_FIREBASE_AUTH_PROJECTS', '') ?? '';
    $projects = [];
    foreach (explode(',', $raw) as $project) {
        $project = trim($project);
        if ($project === '') continue;
        if (!firebase_project_id_is_valid($project)) {
            throw new RuntimeException('Firebase project allowlist configuration is invalid.');
        }
        $projects[$project] = true;
    }
    return array_keys($projects);
}

/** Enforce the owner's two separate Firebase projects and channel-specific token audience. */
function firebase_channel_project_id(array $allowedProjects, string $websiteProject, string $androidProject, string $channel): string {
    $websiteProject = trim($websiteProject);
    $androidProject = trim($androidProject);
    if (!firebase_project_id_is_valid($websiteProject) ||
        !firebase_project_id_is_valid($androidProject) ||
        hash_equals($websiteProject, $androidProject)) {
        throw new RuntimeException('Website and Android Firebase projects must be configured separately.');
    }
    if (!in_array($websiteProject, $allowedProjects, true) ||
        !in_array($androidProject, $allowedProjects, true)) {
        throw new RuntimeException('Both channel Firebase projects must be in the token allowlist.');
    }
    if ($channel === 'website') return $websiteProject;
    if ($channel === 'android') return $androidProject;
    throw new RuntimeException('Unknown customer channel.');
}

/**
 * Fetch Google's Secure Token public certificates with TLS verification and a
 * private, bounded cache. A stale cache is accepted for at most five minutes
 * during a temporary certificate-endpoint outage; otherwise verification fails closed.
 */
function firebase_public_certificates(): array {
    static $memory = null;
    if (is_array($memory)) return $memory;

    $cachePath = env_value(
        'JIC_FIREBASE_CERT_CACHE_FILE',
        dirname(__DIR__, 2) . '/storage/private/firebase-public-certs.json'
    ) ?? '';
    if ($cachePath === '') throw new RuntimeException('Firebase certificate cache is not configured.');

    $publicRoot = realpath(dirname(__DIR__, 2) . '/public');
    $cacheDir = dirname($cachePath);
    if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0700, true) && !is_dir($cacheDir)) {
        throw new RuntimeException('Firebase certificate cache is unavailable.');
    }
    if (is_link($cachePath)) throw new RuntimeException('Firebase certificate cache cannot be a symbolic link.');
    $realDir = realpath($cacheDir);
    if ($realDir === false || ($publicRoot !== false && ($realDir === $publicRoot || str_starts_with($realDir, $publicRoot . DIRECTORY_SEPARATOR)))) {
        throw new RuntimeException('Firebase certificate cache must be outside the public web root.');
    }

    $cached = null;
    if (is_file($cachePath) && is_readable($cachePath) && filesize($cachePath) <= 262144) {
        $cached = json_decode((string)file_get_contents($cachePath), true);
        if (!is_array($cached) || !isset($cached['certificates'], $cached['expires_at'], $cached['stale_until']) || !is_array($cached['certificates'])) {
            $cached = null;
        }
        if ($cached && (int)$cached['expires_at'] > time()) {
            $memory = $cached['certificates'];
            return $memory;
        }
    }

    $url = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';
    $context = stream_context_create([
        'http' => ['timeout' => 5, 'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0, 'header' => "Accept: application/json\r\n"],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $body = @file_get_contents($url, false, $context);
    $status = 0;
    $cacheControl = '';
    foreach (($http_response_header ?? []) as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d+)/i', $header, $m)) $status = (int)$m[1];
        if (stripos($header, 'Cache-Control:') === 0) $cacheControl = trim(substr($header, strlen('Cache-Control:')));
    }

    if (is_string($body) && $status === 200 && strlen($body) <= 262144) {
        $certs = json_decode($body, true);
        if (is_array($certs) && $certs) {
            foreach ($certs as $kid => $pem) {
                if (!is_string($kid) || !is_string($pem) || openssl_x509_read($pem) === false) {
                    throw new RuntimeException('Google certificate response was invalid.');
                }
            }
            $maxAge = 3600;
            if (preg_match('/(?:^|,)\s*max-age=(\d+)/i', $cacheControl, $m)) {
                $maxAge = max(60, min(21600, (int)$m[1]));
            }
            $record = ['certificates' => $certs, 'expires_at' => time() + $maxAge, 'stale_until' => time() + $maxAge + 300];
            $encoded = json_encode($record, JSON_THROW_ON_ERROR);
            // Write to a private sibling file and atomically rename so concurrent
            // requests never read a truncated/partially-written certificate cache.
            $temporaryPath = $cachePath . '.' . bin2hex(random_bytes(8)) . '.tmp';
            if (@file_put_contents($temporaryPath, $encoded, LOCK_EX) === false) {
                throw new RuntimeException('Firebase certificate cache could not be written.');
            }
            @chmod($temporaryPath, 0600);
            if (!@rename($temporaryPath, $cachePath)) {
                @unlink($temporaryPath);
                throw new RuntimeException('Firebase certificate cache could not be replaced atomically.');
            }
            @chmod($cachePath, 0600);
            $memory = $certs;
            return $memory;
        }
    }

    if ($cached && (int)$cached['stale_until'] >= time()) {
        $memory = $cached['certificates'];
        return $memory;
    }
    throw new RuntimeException('Firebase identity verification is temporarily unavailable.');
}

/** Verify a Firebase ID token against an explicit set of project audiences. */
function firebase_verify_identity_token(string $token, array $allowedProjects, ?array $certificates = null, ?int $now = null): array {
    $now = $now ?? time();
    if (strlen($token) > 12000 || $token === '' || count($allowedProjects) === 0) {
        throw new RuntimeException('Customer authentication is not configured.');
    }
    $parts = explode('.', $token);
    if (count($parts) !== 3) throw new RuntimeException('Invalid customer identity token.');

    $header = json_decode(firebase_b64url_decode($parts[0]), true);
    $claims = json_decode(firebase_b64url_decode($parts[1]), true);
    $signature = firebase_b64url_decode($parts[2]);
    if (!is_array($header) || !is_array($claims) || ($header['alg'] ?? null) !== 'RS256' ||
        !is_string($header['kid'] ?? null) || $header['kid'] === '') {
        throw new RuntimeException('Unsupported customer identity token.');
    }

    $project = $claims['aud'] ?? null;
    if (!is_string($project) || !in_array($project, $allowedProjects, true) ||
        ($claims['iss'] ?? null) !== 'https://securetoken.google.com/' . $project) {
        throw new RuntimeException('Customer identity issuer is not allowed.');
    }
    $uid = $claims['sub'] ?? null;
    if (!is_string($uid) || trim($uid) === '' || strlen($uid) > 128 ||
        str_contains($uid, '/') || preg_match('/[\\x00-\\x1F\\x7F]/', $uid)) {
        throw new RuntimeException('Customer identity subject is invalid.');
    }

    foreach (['iat', 'exp', 'auth_time'] as $claim) {
        if (!isset($claims[$claim]) || !is_int($claims[$claim])) {
            throw new RuntimeException('Customer identity token claims are incomplete.');
        }
    }
    if ($claims['iat'] > $now + 60 || $claims['auth_time'] > $now + 60 ||
        $claims['auth_time'] > $claims['iat'] || $claims['exp'] <= $now ||
        $claims['exp'] <= $claims['iat'] || $claims['exp'] - $claims['iat'] > 3600 ||
        (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > $now + 60))) {
        throw new RuntimeException('Customer identity token has expired or is not yet valid.');
    }

    $certificates = $certificates ?? firebase_public_certificates();
    $pem = $certificates[$header['kid']] ?? null;
    if (!is_string($pem)) throw new RuntimeException('Customer identity signing key is unknown.');
    $certificate = openssl_x509_read($pem);
    $publicKey = $certificate === false ? false : openssl_pkey_get_public($certificate);
    if ($publicKey === false) throw new RuntimeException('Customer identity signing key is invalid.');

    $verified = openssl_verify($parts[0] . '.' . $parts[1], $signature, $publicKey, OPENSSL_ALGO_SHA256);
    if ($verified !== 1) throw new RuntimeException('Customer identity token signature is invalid.');

    return [
        'project_id' => $project,
        'uid' => $uid,
        'email' => is_string($claims['email'] ?? null) ? substr($claims['email'], 0, 160) : null,
        'phone_number' => is_string($claims['phone_number'] ?? null) ? substr($claims['phone_number'], 0, 30) : null,
    ];
}

function firebase_identity_from_authorization(?string $authorization, array $allowedProjects): array {
    if (!is_string($authorization) || !preg_match('/^Bearer\s+([A-Za-z0-9_.-]+)$/iD', trim($authorization), $m)) {
        throw new RuntimeException('Customer login is required.');
    }
    return firebase_verify_identity_token($m[1], $allowedProjects);
}
