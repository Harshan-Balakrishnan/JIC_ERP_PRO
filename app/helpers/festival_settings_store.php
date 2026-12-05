<?php
declare(strict_types=1);
require_once __DIR__ . '/festival_schedule.php';

/**
 * Storage foundation only. Callers must authenticate and authorize the actor,
 * enforce CSRF protection, and never expose this helper directly to the public.
 * Requires both festival tables to use transactional InnoDB storage.
 */
final class FestivalRevisionConflict extends RuntimeException {}

/** An absent record is disabled and has revision zero. Corrupt stored values fail closed. */
function festival_settings_read(PDO $pdo): array {
    $row = $pdo->query('SELECT revision, settings_json FROM festival_theme_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['revision' => 0, 'settings' => [
            'festivalMode' => 'off', 'festivalAutoFixed' => '', 'festivalTheme' => '',
            'festivalStartDate' => '', 'festivalEndDate' => '',
        ]];
    }
    $settings = json_decode((string)$row['settings_json'], true, 512, JSON_THROW_ON_ERROR);
    return ['revision' => (int)$row['revision'], 'settings' => festival_validate_settings($settings)];
}

/** Save and record history atomically, rejecting stale edits. No authorization is performed here. */
function festival_settings_save(PDO $pdo, array $settings, int $expectedRevision, int $actorId): array {
    $settings = festival_validate_settings($settings);
    if ($expectedRevision < 0 || $expectedRevision === PHP_INT_MAX || $actorId < 1) {
        throw new InvalidArgumentException('Invalid revision or actor.');
    }
    if ($pdo->inTransaction()) throw new LogicException('Festival save requires its own transaction.');
    $json = json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $pdo->beginTransaction();
    try {
        $row = $pdo->query('SELECT revision FROM festival_theme_settings WHERE id = 1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        $current = $row ? (int)$row['revision'] : 0;
        if ($current !== $expectedRevision) throw new FestivalRevisionConflict('Festival settings changed. Reload before saving.');
        $next = $current + 1;
        if ($row) {
            $stmt = $pdo->prepare('UPDATE festival_theme_settings SET revision = ?, settings_json = ?, updated_by = ? WHERE id = 1');
            $stmt->execute([$next, $json, $actorId]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO festival_theme_settings (id, revision, settings_json, updated_by) VALUES (1, ?, ?, ?)');
            $stmt->execute([$next, $json, $actorId]);
        }
        $stmt = $pdo->prepare('INSERT INTO festival_theme_history (revision, settings_json, changed_by) VALUES (?, ?, ?)');
        $stmt->execute([$next, $json, $actorId]);
        $pdo->commit();
        return ['revision' => $next, 'settings' => $settings];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
