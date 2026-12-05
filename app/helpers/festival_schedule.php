<?php
declare(strict_types=1);

/**
 * Shared schedule semantics only. No storage, network, payment or inventory changes.
 * The owner must confirm variable festival dates before a schedule is published.
 */
function festival_theme_names(): array {
    return [
        'pongal' => 'Pongal',
        'newyear' => 'Sinhala and Tamil New Year',
        'deepavali' => 'Deepavali',
        'vesak' => 'Vesak',
        'halloween' => 'Halloween',
        'christmas' => 'Christmas',
    ];
}

function festival_parse_date(string $value): ?DateTimeImmutable {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Colombo'));
    if (!$date || $date->format('Y-m-d') !== $value || (int)$date->format('Y') < 2000 || (int)$date->format('Y') > 2100) return null;
    return $date;
}

/** Validate an exact, bounded presentation-only configuration. */
function festival_validate_settings(mixed $settings): array {
    $keys = ['festivalMode', 'festivalAutoFixed', 'festivalTheme', 'festivalStartDate', 'festivalEndDate'];
    if (!is_array($settings) || array_diff(array_keys($settings), $keys) || array_diff($keys, array_keys($settings))) {
        throw new InvalidArgumentException('Festival settings fields are incomplete or unknown.');
    }
    foreach ($keys as $key) {
        if (!is_string($settings[$key]) || strlen($settings[$key]) > 32) throw new InvalidArgumentException('Invalid festival setting.');
    }
    if (!in_array($settings['festivalMode'], ['', 'off', 'scheduled'], true) ||
        !in_array($settings['festivalAutoFixed'], ['', 'on'], true)) {
        throw new InvalidArgumentException('Invalid festival mode.');
    }
    if ($settings['festivalMode'] === 'scheduled') {
        if (!array_key_exists($settings['festivalTheme'], festival_theme_names())) throw new InvalidArgumentException('Choose a festival.');
        $start = festival_parse_date($settings['festivalStartDate']);
        $end = festival_parse_date($settings['festivalEndDate']);
        if (!$start || !$end || $end < $start || (int)$start->diff($end)->format('%a') > 30) {
            throw new InvalidArgumentException('Choose valid dates up to 31 days inclusive.');
        }
    }
    return $settings;
}

/** Returns a known theme or null; the caller must fail closed on invalid settings. */
function festival_active_theme(array $settings, DateTimeImmutable $now): ?string {
    $settings = festival_validate_settings($settings);
    $today = $now->setTimezone(new DateTimeZone('Asia/Colombo'))->format('Y-m-d');
    if ($settings['festivalMode'] === 'scheduled' &&
        $today >= festival_parse_date($settings['festivalStartDate'])->modify('-7 days')->format('Y-m-d') && $today <= $settings['festivalEndDate']) {
        return $settings['festivalTheme'];
    }
    if ($settings['festivalAutoFixed'] === 'on') {
        $monthDay = substr($today, 5);
        if ($monthDay >= '10-24' && $monthDay <= '10-31') return 'halloween';
        if ($monthDay >= '12-18' && $monthDay <= '12-25') return 'christmas';
    }
    return null;
}
