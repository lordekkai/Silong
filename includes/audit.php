<?php
/**
 * SILONG - includes/audit.php
 * ONE central function for the audit trail (Security Feature 04).
 * Records who did what and when. NEVER pass passwords or keys to it.
 */

/** Log an action for the signed-in user (or "guest" when nobody is signed in). */
function logAudit(string $action, string $module, string $description): void
{
    $u = currentUser();
    logAuditAs($u['id'] ?? null, $u['username'] ?? null, $action, $module, $description);
}

/** Log an action for a specific user (used by the login code before a session exists). */
function logAuditAs(?int $userId, ?string $username, string $action, string $module, string $description): void
{
    $sql = 'INSERT INTO audit_logs (user_id, username_snapshot, action, module, description, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?)';
    $values = [
        $username !== null ? mb_substr($username, 0, 50) : null,
        mb_substr($action, 0, 60),
        mb_substr($module, 0, 40),
        mb_substr($description, 0, 500),
        clientIp(),
        mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
    ];
    try {
        getDB()->prepare($sql)->execute(array_merge([$userId], $values));
    } catch (PDOException $e) {
        try {   // e.g. the user no longer exists after a restore: keep the log, drop the link
            getDB()->prepare($sql)->execute(array_merge([null], $values));
        } catch (Throwable $e2) {
            logSystemError('Audit log failed: ' . $e2->getMessage());
        }
    }
}

/** How many times an action was logged recently from this IP address. */
function countRecentAudit(string $action, int $minutes): int
{
    $stmt = getDB()->prepare('SELECT COUNT(*) FROM audit_logs WHERE action = ? AND ip_address = ?
                              AND created_at >= (NOW() - INTERVAL ? MINUTE) AND is_demo = 0');
    $stmt->execute([$action, clientIp(), $minutes]);
    return (int)$stmt->fetchColumn();
}
