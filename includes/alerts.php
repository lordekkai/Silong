<?php
/**
 * SILONG - includes/alerts.php
 * Intrusion alerts (Security Feature 05). Alerts only WARN the administrator.
 * Nothing here bans a user: unlocking is an administrator decision.
 */

/**
 * Create an alert unless an identical OPEN one was raised in the last
 * $dedupeMinutes (prevents flooding). Also sends in-app notifications.
 */
function createAlert(string $type, string $severity, string $description, ?int $userId = null, int $dedupeMinutes = 15): void
{
    try {
        $db = getDB();
        $ip = clientIp();
        $dup = $db->prepare('SELECT id FROM security_alerts WHERE alert_type = ? AND ip_address <=> ? AND related_user_id <=> ?
                             AND status = ? AND detected_at >= (NOW() - INTERVAL ? MINUTE) LIMIT 1');
        $dup->execute([$type, $ip, $userId, 'open', $dedupeMinutes]);
        if ($dup->fetch()) {
            return;
        }
        $db->prepare('INSERT INTO security_alerts (alert_type, severity, description, related_user_id, ip_address)
                      VALUES (?, ?, ?, ?, ?)')->execute([$type, $severity, mb_substr($description, 0, 500), $userId, $ip]);
        notifyAdmins('Security alert: ' . $type, $description);
    } catch (Throwable $e) {
        logSystemError('Alert failed: ' . $e->getMessage());
    }
}

/** In-app notification for every active administrator. */
function notifyAdmins(string $title, string $message): void
{
    $db = getDB();
    $admins = $db->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
    $ins = $db->prepare('INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)');
    foreach ($admins as $adminId) {
        $ins->execute([$adminId, mb_substr($title, 0, 100), mb_substr($message, 0, 255)]);
    }
}

/** Five or more failed logins from one IP within 15 minutes. */
function checkIpFailures(string $ip): void
{
    $stmt = getDB()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND was_successful = 0
                              AND is_demo = 0 AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)');
    $stmt->execute([$ip]);
    $n = (int)$stmt->fetchColumn();
    if ($n >= 5) {
        createAlert('Repeated Failed Logins From One IP', 'high', "$n failed logins from $ip within 15 minutes", null, 15);
    }
}

/** Parameter tampering / malformed requests (e.g. an id that is not a number). */
function invalidRequest(string $detail): void
{
    logAudit('Invalid Request', 'Security', mb_substr($detail, 0, 300) . ' (' . requestPath() . ')');
    createAlert('Invalid Request Pattern', 'low', mb_substr($detail, 0, 300), currentUser()['id'] ?? null, 10);
    showErrorPage(400, 'Invalid request', 'The request contained values that are not allowed.');
}
