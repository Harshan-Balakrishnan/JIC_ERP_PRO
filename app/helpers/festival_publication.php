<?php
declare(strict_types=1);
require_once __DIR__ . '/festival_schedule.php';

/** A short-lived presentation-only snapshot; never includes account or schedule data. */
function festival_public_snapshot(array $settings, DateTimeImmutable $now): array {
    $local = $now->setTimezone(new DateTimeZone('Asia/Colombo'));
    $midnight = $local->setTime(0, 0)->modify('+1 day');
    $expires = $now->modify('+5 minutes');
    if ($midnight < $expires) $expires = $midnight;
    $utc = new DateTimeZone('UTC');
    return [
        'schemaVersion' => 1,
        'theme' => festival_active_theme($settings, $now),
        'generatedAt' => $now->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
        'expiresAt' => $expires->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
    ];
}
