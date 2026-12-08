<?php
/**
 * SILONG - includes/auth.php
 * Secure login, sessions and lockout.
 */

// A valid bcrypt hash of a random string. Used so that "unknown username" takes
// the same time as "wrong password" (no timing clue about which usernames exist).
const DUMMY_HASH = '$2y$10$CcfhF0gmImchrwo5LrSL1O5zTfWJF/zHieQC5HckvuqtVfKk/kHza';

function startSecureSession(): void
{
    ini_set('session.use_strict_mode', '1');     // refuse session IDs we did not create
    ini_set('session.use_only_cookies', '1');    // never accept the ID from the URL
    session_name('SILONGSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => isHttps(),     // Secure flag whenever HTTPS is used
        'httponly' => true,          // JavaScript cannot read the cookie
        'samesite' => 'Strict',      // not sent on cross-site requests
    ]);
    session_start();
}

/** First page for the signed-in user: tenants go to their portal, staff and admin to the dashboard. */
function homePath(): string
{
    return (($_SESSION['user']['role'] ?? '') === 'tenant') ? 'portal/index.php' : 'dashboard.php';
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function isLoggedIn(): bool
{
    return !empty($_SESSION['user']['id']);
}

/** Protect a page: must be signed in, active, and not timed out. */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        redirect('login.php');
    }
    $timeout = max(5, (int)setting('session_timeout_minutes', '30')) * 60;
    if (time() - (int)($_SESSION['last_activity'] ?? 0) > $timeout) {
        logAudit('Logout', 'Authentication', 'Session expired after inactivity');
        destroySession();
        session_start();
        flash('warning', 'You were signed out after a period of inactivity.');
        redirect('login.php');
    }
    // Re-check the account on every request: deactivated users lose access at once.
    $stmt = getDB()->prepare('SELECT id, username, full_name, role, status, must_change_password FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user']['id']]);
    $row = $stmt->fetch();
    if (!$row || $row['status'] !== 'active') {
        destroySession();
        session_start();
        flash('danger', 'Your session is no longer valid. Please sign in again.');
        redirect('login.php');
    }
    $_SESSION['user'] = ['id' => (int)$row['id'], 'username' => $row['username'],
                         'full_name' => $row['full_name'], 'role' => $row['role']];
    $_SESSION['last_activity'] = time();

    if ($row['must_change_password'] && basename($_SERVER['SCRIPT_NAME']) !== 'ChangePassword.php'
        && basename($_SERVER['SCRIPT_NAME']) !== 'logout.php') {
        redirect('ChangePassword.php');
    }
}

function destroySession(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'],
                  'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
    }
    session_destroy();
}

function logoutUser(): void
{
    logAudit('Logout', 'Authentication', 'User signed out');
    destroySession();
}

function recordLoginAttempt(?int $userId, string $username, bool $success): void
{
    getDB()->prepare('INSERT INTO login_attempts (user_id, username_attempted, ip_address, user_agent, was_successful)
                      VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, mb_substr($username, 0, 50), clientIp(), mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255), $success ? 1 : 0]);
}

/** Update the failure count while holding the user row, so parallel guesses cannot overwrite each other. */
function registerFailedLogin(PDO $db, int $userId, int $max, int $minutes): array
{
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('SELECT failed_attempts, locked_until FROM users WHERE id = ? FOR UPDATE');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if (!$row) { $db->commit(); return ['attempts' => 0, 'locked_until' => null, 'new_lock' => false, 'already_locked' => false]; }

        $wasLocked = $row['locked_until'] && strtotime($row['locked_until']) > time();
        if ($wasLocked) {
            $db->commit();
            return ['attempts' => (int)$row['failed_attempts'], 'locked_until' => $row['locked_until'], 'new_lock' => false, 'already_locked' => true];
        }

        $base = $row['locked_until'] ? 0 : (int)$row['failed_attempts'];
        $attempts = $base + 1;
        $until = $attempts >= $max ? date('Y-m-d H:i:s', time() + $minutes * 60) : null;
        $db->prepare('UPDATE users SET failed_attempts = ?, locked_until = ? WHERE id = ?')->execute([$attempts, $until, $userId]);
        $db->commit();
        return ['attempts' => $attempts, 'locked_until' => $until, 'new_lock' => $until !== null, 'already_locked' => false];
    } catch (Throwable $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $e;
    }
}

/**
 * Try to sign in. Returns ['ok' => bool, 'message' => string].
 * The error text never says whether the USERNAME exists.
 */
function attemptLogin(string $username, string $password): array
{
    $db    = getDB();
    $ip    = clientIp();
    $max   = min(5, max(3, (int)setting('max_login_attempts', '5')));
    $mins  = max(1, (int)setting('lockout_minutes', '15'));
    $generic = ['ok' => false, 'message' => 'Invalid username or password.'];

    $stmt = $db->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user) {                                          // unknown username
        password_verify($password, DUMMY_HASH);
        recordLoginAttempt(null, $username, false);
        logAuditAs(null, $username, 'Failed Login', 'Authentication', 'Failed login attempt');
        checkIpFailures($ip);
        return $generic;
    }

    $uid    = (int)$user['id'];
    $locked = $user['locked_until'] && strtotime($user['locked_until']) > time();

    if ($locked) {                                         // still locked: do not even check the password
        recordLoginAttempt($uid, $username, false);
        logAuditAs($uid, $user['username'], 'Failed Login', 'Authentication', 'Login attempted while the account is locked');
        checkIpFailures($ip);
        return ['ok' => false, 'message' => 'This account is locked after too many failed attempts. Try again after '
                . date('g:i A', strtotime($user['locked_until'])) . ' or ask an administrator to unlock it.'];
    }

    $passwordValid = password_verify($password, $user['password_hash']);
    if ($user['status'] !== 'active' || !$passwordValid) {
        $failure = registerFailedLogin($db, $uid, $max, $mins);
        if ($failure['already_locked']) {
            recordLoginAttempt($uid, $username, false);
            logAuditAs($uid, $user['username'], 'Failed Login', 'Authentication', 'Login attempted while the account is locked');
            checkIpFailures($ip);
            return ['ok' => false, 'message' => 'This account is locked after too many failed attempts. Try again after '
                    . date('g:i A', strtotime($failure['locked_until'])) . ' or ask an administrator to unlock it.'];
        }
        $attempts = $failure['attempts'];
        recordLoginAttempt($uid, $username, false);
        logAuditAs($uid, $user['username'], 'Failed Login', 'Authentication', "Failed login attempt ($attempts of $max)");

        if ($failure['new_lock']) {                        // LOCK THE ACCOUNT
            logAuditAs($uid, $user['username'], 'Account Locked', 'Security', "Account locked for $mins minutes after $attempts failed attempts");
            createAlert('Account Locked', 'medium', "Account '{$user['username']}' was locked after $attempts failed logins", $uid, 15);
            $lockCount = $db->prepare("SELECT COUNT(*) FROM audit_logs WHERE action = 'Account Locked' AND user_id = ? AND is_demo = 0
                                       AND created_at >= (NOW() - INTERVAL 24 HOUR)");
            $lockCount->execute([$uid]);
            if ((int)$lockCount->fetchColumn() >= 3) {
                createAlert('Repeated Account Lockouts', 'high', "Account '{$user['username']}' was locked 3 or more times in 24 hours", $uid, 60);
            }
            checkIpFailures($ip);
            return ['ok' => false, 'message' => "Too many failed attempts. This account is locked for $mins minutes."];
        }
        if ($attempts >= 3) {
            createAlert('Multiple Failed Logins', 'medium', "$attempts failed logins for account '{$user['username']}'", $uid, 15);
        }
        checkIpFailures($ip);
        return $generic;
    }

    // ---- SUCCESS ----
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $uid]);
    }
    $db->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login = NOW() WHERE id = ?')->execute([$uid]);

    session_regenerate_id(true);             // new session ID: blocks session fixation
    unset($_SESSION['csrf']);                // new CSRF token too
    $_SESSION['user'] = ['id' => $uid, 'username' => $user['username'], 'full_name' => $user['full_name'], 'role' => $user['role']];
    $_SESSION['last_activity'] = time();

    recordLoginAttempt($uid, $username, true);
    logAuditAs($uid, $user['username'], 'Successful Login', 'Authentication', 'User signed in');
    return ['ok' => true, 'message' => ''];
}
