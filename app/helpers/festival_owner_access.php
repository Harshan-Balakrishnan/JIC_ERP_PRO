<?php
declare(strict_types=1);
/** Check the live account state and role, not just the role cached in the session. */
function festival_owner_can_manage(PDO $pdo, int $userId): bool {
    if ($userId < 1) return false;
    $stmt = $pdo->prepare('SELECT r.name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.status = ? AND u.deleted_at IS NULL');
    $stmt->execute([$userId, 'active']);
    $role = $stmt->fetchColumn();
    return is_string($role) && in_array($role, ['Owner', 'Super Admin'], true);
}
