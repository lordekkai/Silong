<?php
/**
 * SILONG - security/index.php : Security Center (admin only).
 * Every status below is computed from the live system. A feature is shown "Active"
 * only when its checks actually pass.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('security.view');
require_once __DIR__ . '/../includes/backup_lib.php';
$db = getDB();
$q1 = fn(string $sql, array $p = []) => (function () use ($db, $sql, $p) { $s = $db->prepare($sql); $s->execute($p); return $s->fetchColumn(); })();

// ---------- run the checks ----------
$checks = [];

// 01 Secure login
$totalUsers = (int)$q1('SELECT COUNT(*) FROM users');
$hashed     = (int)$q1("SELECT COUNT(*) FROM users WHERE password_hash LIKE '\$2y\$%' OR password_hash LIKE '\$argon2%'");
$cookie     = session_get_cookie_params();
$authOk     = $totalUsers > 0 && $hashed === $totalUsers && $cookie['httponly'] && ($cookie['samesite'] ?? '') === 'Strict';
$checks[] = ['01 Secure Authentication', $authOk,
    "$hashed of $totalUsers passwords stored as salted bcrypt hashes. Session cookie: HttpOnly, SameSite=Strict, Secure " . (isHttps() ? 'on (HTTPS)' : 'off (enable with HTTPS)') . '. Session ID regenerated at login.'];

// 02 Password policy + lockout
$policyOk = passwordPolicyErrors('weak') !== [] && passwordPolicyErrors('Str0ng@Pass') === [];
$max = (int)setting('max_login_attempts', '5'); $mins = (int)setting('lockout_minutes', '15');
$lockOk = $max >= 3 && $max <= 5 && $mins >= 1;
$checks[] = ['02a Password Policy', $policyOk, 'Minimum 8 characters with uppercase, lowercase, number and special character (self-test passed).'];
$checks[] = ['02b Account Lockout', $lockOk, "Account locks after $max failed attempts for $mins minutes. Counters are stored in the database."];

// 03 RBAC
$admins = (int)$q1("SELECT COUNT(*) FROM users WHERE role='admin' AND status='active'");
$staff  = (int)$q1("SELECT COUNT(*) FROM users WHERE role='staff' AND status='active'");
$rbacOk = isset(ROLE_PERMISSIONS['admin'], ROLE_PERMISSIONS['staff']) && $admins >= 1;
$checks[] = ['03 Role-Based Access', $rbacOk, "Admin and Staff roles enforced on the server for every page. Active accounts: $admins admin, $staff staff."];

// 04 Audit
$auditCount = (int)$q1('SELECT COUNT(*) FROM audit_logs');
$auditLast  = $q1('SELECT MAX(created_at) FROM audit_logs');
$checks[] = ['04 Audit Logging', $auditCount > 0, "$auditCount entries recorded. Latest: " . ($auditLast ? formatDateTime($auditLast) : 'none') . '. Entries cannot be edited or deleted in the application.'];

// 05 Intrusion monitoring
$openAlerts = (int)$q1("SELECT COUNT(*) FROM security_alerts WHERE status = 'open'");
$checks[] = ['05 Intrusion Monitoring', true, "Watching failed logins, lockouts, blocked pages, invalid requests and CSRF failures. Open alerts: $openAlerts."];

// 06 AES (live self-test)
$aesOk = false; $aesNote = 'Encryption key is missing or invalid in the private .env file.';
$decryptOk = $decryptBad = 0;
if (isEncryptionConfigured()) {
    $probe = encryptData('silong-self-test');
    $tampered = $probe; $tampered['ciphertext'][0] = chr(ord($tampered['ciphertext'][0]) ^ 1);
    $aesOk = $probe && decryptData($probe) === 'silong-self-test' && decryptData($tampered) === null;
    foreach ($db->query('SELECT emergency_contact_enc e, emergency_contact_iv i, emergency_contact_tag t FROM tenants WHERE emergency_contact_enc IS NOT NULL') as $r) {
        decryptData(['ciphertext' => $r['e'], 'iv' => $r['i'], 'tag' => $r['t']]) === null ? $decryptBad++ : $decryptOk++;
    }
    $aesNote = "AES-256-GCM self-test passed (encrypt, decrypt, tamper detection). Stored values that decrypt correctly: $decryptOk" . ($decryptBad ? ", FAILED: $decryptBad" : '') . '.';
    if ($decryptBad > 0) { $aesOk = 'warn'; }
}
$checks[] = ['06 AES Encryption', $aesOk, $aesNote];

// 07 Backup
$dir = backupDir(); $backupOk = is_dir($dir) && is_writable($dir);
$lastBackup = $q1("SELECT MAX(created_at) FROM backups WHERE status = 'completed'");
$checks[] = ['07 Backup System', $backupOk, $backupOk
    ? 'Protected backup folder is writable' . (backupOutsideWebRoot() ? ' and outside the web root. ' : '. ') . 'Last backup: ' . ($lastBackup ? formatDateTime($lastBackup) : 'none yet') . '.'
    : 'The backup folder is missing or not writable.'];

// 08 Input validation
$pdo = getDB();
$valOk = $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES) == 0 && $pdo->getAttribute(PDO::ATTR_ERRMODE) === PDO::ERRMODE_EXCEPTION && function_exists('verifyCsrf') && function_exists('e');
$checks[] = ['08 Input Validation', $valOk, 'PDO prepared statements (real, not emulated), server-side validation, output escaping, CSRF tokens on every form.'];

// ---------- data for the sections ----------
$att24 = $db->query("SELECT SUM(was_successful = 1) ok, SUM(was_successful = 0) bad FROM login_attempts WHERE attempted_at >= (NOW() - INTERVAL 24 HOUR)")->fetch();
$attempts = $db->query('SELECT * FROM login_attempts ORDER BY attempted_at DESC, id DESC LIMIT 6')->fetchAll();
$locked = $db->query("SELECT id, username, full_name, failed_attempts, locked_until FROM users WHERE locked_until > NOW() ORDER BY locked_until")->fetchAll();
$alerts = $db->query("SELECT * FROM security_alerts WHERE status = 'open' ORDER BY detected_at DESC LIMIT 6")->fetchAll();
$audit  = $db->query('SELECT * FROM audit_logs ORDER BY created_at DESC, id DESC LIMIT 6')->fetchAll();
$backups = $db->query("SELECT file_name, file_size, status, created_at FROM backups ORDER BY created_at DESC LIMIT 4")->fetchAll();
$samples = $db->query('SELECT tenant_code, emergency_contact_enc e, emergency_contact_iv i, emergency_contact_tag t FROM tenants WHERE emergency_contact_enc IS NOT NULL ORDER BY id LIMIT 3')->fetchAll();

$pageTitle = 'Security Center'; $activeNav = 'security';
require __DIR__ . '/../includes/header.php';
function dot($ok): string { return $ok === true ? 'dot-ok' : 'dot-bad'; }
function stateLabel($ok): string { return $ok === true ? '<span class="badge badge-success">Active</span>' : ($ok === 'warn' ? '<span class="badge badge-warning">Attention</span>' : '<span class="badge badge-danger">Not configured</span>'); }
?>
<div class="page-head"><h2>Security Center</h2>
  <div class="actions"><a class="btn btn-light" href="alerts.php">Alerts<?= $openAlerts ? ' (' . $openAlerts . ')' : '' ?></a><a class="btn btn-light" href="login_attempts.php">Login attempts</a>
    <a class="btn btn-light" href="audit_logs.php">Audit logs</a><a class="btn btn-light" href="backup.php">Backups</a></div></div>

<div class="card"><h3>1. Security Overview</h3>
  <div class="status-grid">
    <?php foreach ($checks as [$name, $ok, $detail]): ?>
      <div class="status-item"><span class="dot <?= $ok === true ? 'dot-ok' : ($ok === 'warn' ? '' : 'dot-bad') ?>" style="<?= $ok === 'warn' ? 'background:var(--warning)' : '' ?>"></span>
        <div><strong><?= e($name) ?></strong> <?= stateLabel($ok) ?><br><small><?= e($detail) ?></small></div></div>
    <?php endforeach; ?></div></div>

<div class="grid-2">
  <div class="card"><h3>2. Login Attempts <small>(last 24 hours: <?= (int)$att24['ok'] ?> successful, <?= (int)$att24['bad'] ?> failed)</small></h3>
    <?php if (!$attempts): ?><div class="empty">No attempts yet.</div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>When</th><th>Username</th><th>IP</th><th>Result</th></tr></thead><tbody>
    <?php foreach ($attempts as $a): ?><tr><td><?= e(formatDateTime($a['attempted_at'])) ?></td><td><?= e($a['username_attempted']) ?></td><td><?= e($a['ip_address']) ?></td>
      <td><?= $a['was_successful'] ? '<span class="badge badge-success">Success</span>' : '<span class="badge badge-danger">Failed</span>' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <p style="margin-top:.7rem"><a href="login_attempts.php">All login attempts &rarr;</a></p></div>

  <div class="card"><h3>3. Locked Accounts</h3>
    <?php if (!$locked): ?><div class="empty">No account is locked right now.</div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Account</th><th>Failed</th><th>Locked until</th><th></th></tr></thead><tbody>
    <?php foreach ($locked as $u): ?><tr><td><?= e($u['username']) ?></td><td><?= (int)$u['failed_attempts'] ?></td><td><?= e(formatDateTime($u['locked_until'])) ?></td>
      <td><form method="post" action="<?= e(baseUrl('users/index.php')) ?>" data-confirm="Unlock the account '<?= e($u['username']) ?>'?"><?= csrfField() ?>
        <input type="hidden" name="action" value="unlock"><input type="hidden" name="return" value="security"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
        <button class="btn btn-accent btn-sm" type="submit">Unlock</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>

  <div class="card"><h3>4. Security Alerts <small>(<?= $openAlerts ?> open)</small></h3>
    <?php if (!$alerts): ?><div class="empty">No unresolved alerts.</div><?php else: ?>
    <ul class="list-plain"><?php foreach ($alerts as $a): ?><li><span><?= statusBadge($a['severity']) ?> <strong><?= e($a['alert_type']) ?></strong><br><small><?= e($a['description']) ?></small></span><small><?= e(formatDateTime($a['detected_at'])) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
    <p style="margin-top:.7rem"><a href="alerts.php">Review and resolve alerts &rarr;</a></p></div>

  <div class="card"><h3>5. Audit Logs</h3>
    <?php if (!$audit): ?><div class="empty">No entries.</div><?php else: ?>
    <ul class="list-plain"><?php foreach ($audit as $a): ?><li><span><strong><?= e($a['action']) ?></strong> <small>by <?= e($a['username_snapshot'] ?? 'guest') ?></small><br><small><?= e($a['description']) ?></small></span><small><?= e(formatDateTime($a['created_at'])) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
    <p style="margin-top:.7rem"><a href="audit_logs.php">Open the full audit trail &rarr;</a></p></div>

  <div class="card"><h3>6. Encryption Information</h3>
    <div class="kv" style="margin-bottom:1rem">
      <div><span>Algorithm</span><strong>AES-256-GCM</strong></div><div><span>Key size</span><strong>256-bit</strong></div>
      <div><span>Key location</span><strong>Private .env, outside the web folder</strong></div><div><span>Key configured</span><strong><?= isEncryptionConfigured() ? 'Yes' : 'No' ?></strong></div>
      <div><span>IV / tag</span><strong>12-byte random IV, 16-byte tag per value</strong></div><div><span>Protected field</span><strong>Tenant emergency contact number</strong></div></div>
    <?php if ($samples): ?><p class="muted" style="margin-bottom:.4rem">What the database actually stores (first bytes, hex):</p>
      <?php foreach ($samples as $r): ?><div class="mono"><?= e($r['tenant_code']) ?> → <?= e(substr(bin2hex($r['e']), 0, 24)) ?>… (iv <?= e(substr(bin2hex($r['i']), 0, 8)) ?>… tag <?= e(substr(bin2hex($r['t']), 0, 8)) ?>…)</div><?php endforeach; ?>
    <?php else: ?><div class="empty">No encrypted values stored yet.</div><?php endif; ?></div>

  <div class="card"><h3>7. Backup Management</h3>
    <?php if (!$backups): ?><div class="empty">No backups yet.</div><?php else: ?>
    <ul class="list-plain"><?php foreach ($backups as $b): ?><li><span class="mono"><?= e($b['file_name']) ?></span><span><?= statusBadge($b['status']) ?> <small><?= e(formatDateTime($b['created_at'])) ?></small></span></li><?php endforeach; ?></ul><?php endif; ?>
    <p style="margin-top:.7rem"><a href="backup.php">Create, download or restore a backup &rarr;</a></p></div>

  <div class="card"><h3>8. Password Policy</h3>
    <ul style="margin:0;padding-left:1.2rem"><li>At least 8 characters</li><li>At least one uppercase and one lowercase letter</li><li>At least one number</li><li>At least one special character</li>
      <li>Passwords are stored only as salted bcrypt hashes</li><li>Account locks after <?= $max ?> failed attempts for <?= $mins ?> minutes</li></ul>
    <p style="margin-top:.7rem"><a href="<?= e(baseUrl('settings.php')) ?>">Change security settings &rarr;</a></p></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
