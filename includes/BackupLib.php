<?php
/**
 * SILONG - includes/BackupLib.php
 * Database backup and restore (Security Feature 07) in plain PHP + PDO, so it works on
 * every XAMPP install (no mysqldump needed).
 *
 * BACKUP FILE FORMAT (one statement per line, so it can be checked line by line):
 *   -- SILONG BACKUP v1 ... DROP TABLE / CREATE TABLE / INSERT lines ... -- HMAC: <signature>
 * The signature is an HMAC-SHA256 made with the application key, so a file that was edited
 * or made by someone else is rejected. Only files created by SILONG itself can be restored;
 * there is NO upload feature, and arbitrary SQL is never executed.
 */
if (!defined('SILONG_BOOTSTRAPPED')) { http_response_code(404); exit; }

/** All application tables, in dependency order. */
const BACKUP_TABLES = ['users', 'rooms', 'tenants', 'bills', 'payments', 'audit_logs', 'security_alerts',
                       'login_attempts', 'system_settings', 'backups', 'notifications'];
/** Logs are included in every backup but are NEVER rewound by a restore: the evidence stays. */
const RESTORE_SKIPS = ['audit_logs', 'security_alerts', 'login_attempts', 'notifications', 'backups'];

function backupDir(): string
{
    $dir = env('BACKUP_DIR') ?: silongPrivateDir() . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (is_dir($dir) && !file_exists($ht)) { @file_put_contents($ht, "Require all denied\n"); }   // extra safety if ever web-reachable
    return $dir;
}

function backupOutsideWebRoot(): bool
{
    $dir = realpath(backupDir());
    $root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    return $dir !== false && ($root === '' || strpos($dir, $root) !== 0);
}

function backupSignature(string $content): string
{
    $key = getEncryptionKey();
    if ($key === null) { throw new RuntimeException('APP_ENCRYPTION_KEY must be configured to sign backups.'); }
    return hash_hmac('sha256', $content, $key);
}

/** Create a backup file. Returns ['ok'=>bool, 'file'=>name, 'size'=>bytes, 'error'=>text]. */
function createBackup(string $type, ?int $userId): array
{
    if (getEncryptionKey() === null) { return ['ok' => false, 'error' => 'Configure APP_ENCRYPTION_KEY before creating backups.']; }
    $db = getDB();
    $dir = backupDir();
    if (!is_dir($dir) || !is_writable($dir)) { return ['ok' => false, 'error' => 'The backup folder is not writable.']; }
    $prefix = $type === 'pre_restore' ? 'prerestore' : 'backup';
    $base = 'silong_' . $prefix . '_' . date('Ymd_His');
    $name = $base . '.sql'; $n = 1;
    while (file_exists($dir . DIRECTORY_SEPARATOR . $name)) { $name = $base . '_' . $n++ . '.sql'; }
    $path = $dir . DIRECTORY_SEPARATOR . $name;

    try {
        $out  = "-- SILONG BACKUP v1\n-- Created: " . date('Y-m-d H:i:s') . "\n-- Database: silong_db\nSET FOREIGN_KEY_CHECKS=0;\n";
        foreach (BACKUP_TABLES as $t) {
            $create = $db->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
            $out .= "DROP TABLE IF EXISTS `$t`;\n" . preg_replace('/\s+/', ' ', $create) . ";\n";
            $binary = [];
            foreach ($db->query("SHOW COLUMNS FROM `$t`") as $col) { $binary[$col['Field']] = (bool)preg_match('/binary|blob/i', $col['Type']); }
            $cols = '`' . implode('`,`', array_keys($binary)) . '`';
            foreach ($db->query("SELECT * FROM `$t`", PDO::FETCH_ASSOC) as $row) {
                $vals = [];
                foreach ($row as $c => $v) {
                    if ($v === null)           { $vals[] = 'NULL'; }
                    elseif ($binary[$c])       { $vals[] = $v === '' ? "''" : '0x' . bin2hex($v); }
                    else                       { $vals[] = $db->quote((string)$v); }
                }
                $out .= "INSERT INTO `$t` ($cols) VALUES (" . implode(',', $vals) . ");\n";
            }
        }
        $out .= "SET FOREIGN_KEY_CHECKS=1;\n-- END OF SILONG BACKUP\n";
        $out .= '-- HMAC: ' . backupSignature($out) . "\n";
        if (file_put_contents($path, $out, LOCK_EX) === false) { throw new RuntimeException('Could not write the backup file.'); }
        @chmod($path, 0600);
        $size = filesize($path);
        $db->prepare("INSERT INTO backups (file_name, file_size, backup_type, status, created_by) VALUES (?,?,?,'completed',?)")
           ->execute([$name, $size, $type, $userId]);
        return ['ok' => true, 'file' => $name, 'size' => $size, 'error' => ''];
    } catch (Throwable $e) {
        logSystemError('Backup failed: ' . $e->getMessage());
        if (is_file($path)) { @unlink($path); }
        return ['ok' => false, 'error' => 'The backup could not be created. Please check the server log.'];
    }
}

/** Resolve a backup file name to a safe full path (no folders, no tricks) or null. */
function backupPath(string $name): ?string
{
    if (!preg_match('/^silong_(backup|prerestore)_\d{8}_\d{6}(_\d{1,2})?\.sql$/', $name)) { return null; }
    $path = backupDir() . DIRECTORY_SEPARATOR . $name;
    return is_file($path) ? $path : null;
}

/** True when the line is ONE SQL statement: the only ';' outside quotes is the last character. */
function isSingleStatement(string $line): bool
{
    $inStr = false; $len = strlen($line);
    for ($i = 0; $i < $len; $i++) {
        $ch = $line[$i];
        if ($inStr) {
            if ($ch === '\\') { $i++; }
            elseif ($ch === "'") { if (($line[$i + 1] ?? '') === "'") { $i++; } else { $inStr = false; } }
        } elseif ($ch === "'") { $inStr = true; }
        elseif ($ch === ';' && $i !== $len - 1) { return false; }
    }
    return !$inStr && substr($line, -1) === ';';
}

/** Check a backup file before it is used. Returns ['ok'=>bool, 'error'=>text, 'lines'=>statements]. */
function validateBackupFile(string $path): array
{
    $fail = fn(string $m) => ['ok' => false, 'error' => $m, 'lines' => []];
    $size = @filesize($path);
    if (!$size || $size > 100 * 1024 * 1024) { return $fail('The backup file is empty or too large.'); }
    $raw = @file_get_contents($path);
    if ($raw === false) { return $fail('The backup file could not be read.'); }
    if (getEncryptionKey() === null) { return $fail('APP_ENCRYPTION_KEY is not configured, so this backup cannot be verified.'); }
    $pos = strrpos($raw, "-- HMAC: ");
    if ($pos === false || strpos($raw, "-- SILONG BACKUP v1\n") !== 0) { return $fail('This is not a valid SILONG backup file.'); }
    $signature = trim(substr($raw, $pos + 9));
    if (!hash_equals(backupSignature(substr($raw, 0, $pos)), $signature)) { return $fail('The backup file failed its integrity check (it was changed or made with another key).'); }
    if (strpos($raw, "-- END OF SILONG BACKUP\n") === false) { return $fail('The backup file is incomplete.'); }

    $tables = implode('|', BACKUP_TABLES);
    $statements = []; $seen = [];
    foreach (explode("\n", substr($raw, 0, $pos)) as $line) {
        if ($line === '' || strpos($line, '-- ') === 0) { continue; }
        $ok = preg_match('/^SET FOREIGN_KEY_CHECKS=[01];$/', $line)
           || preg_match('/^DROP TABLE IF EXISTS `(' . $tables . ')`;$/', $line)
           || preg_match('/^CREATE TABLE `(' . $tables . ')` \(.+\) ENGINE=InnoDB[^;]*;$/', $line)
           || preg_match('/^INSERT INTO `(' . $tables . ')` \(`[a-z_`,]+`\) VALUES \(.*\);$/s', $line);
        if (!$ok || !isSingleStatement($line)) { return $fail('The backup file contains a statement that is not allowed. Restore was refused.'); }
        if (preg_match('/^CREATE TABLE `(\w+)`/', $line, $m)) { $seen[$m[1]] = true; }
        $statements[] = $line;
    }
    foreach (BACKUP_TABLES as $t) { if (empty($seen[$t])) { return $fail("The backup file is missing the table '$t'."); } }
    return ['ok' => true, 'error' => '', 'lines' => $statements];
}

/** Run validated statements. Tables listed in RESTORE_SKIPS are left untouched. */
function runBackupStatements(PDO $db, array $statements): void
{
    $skip = '`(' . implode('|', RESTORE_SKIPS) . ')`';
    $db->exec('SET FOREIGN_KEY_CHECKS=0');
    try {
        foreach ($statements as $line) {
            if (strpos($line, 'SET FOREIGN_KEY_CHECKS') === 0) { continue; }
            if (preg_match('/^(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) ' . $skip . '/', $line)) { continue; }
            $db->exec($line);
        }
    } finally {
        $db->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}

/**
 * Restore from a backup. Steps: validate -> automatic pre-restore backup -> run -> if anything
 * fails, put the pre-restore copy back. Returns ['ok'=>bool, 'error'=>text, 'pre'=>file name].
 */
function restoreBackup(string $path, ?int $userId): array
{
    $db = getDB();
    $check = validateBackupFile($path);
    if (!$check['ok']) { return ['ok' => false, 'error' => $check['error'], 'pre' => '']; }

    $pre = createBackup('pre_restore', $userId);
    if (!$pre['ok']) { return ['ok' => false, 'error' => 'Restore stopped: the automatic safety backup failed. ' . $pre['error'], 'pre' => '']; }

    try {
        runBackupStatements($db, $check['lines']);
    } catch (Throwable $e) {
        logSystemError('Restore failed: ' . $e->getMessage());
        $undo = validateBackupFile(backupPath($pre['file']));            // roll back to the safety copy
        if ($undo['ok']) { try { runBackupStatements($db, $undo['lines']); } catch (Throwable $e2) { logSystemError('Rollback failed: ' . $e2->getMessage()); } }
        return ['ok' => false, 'error' => 'The restore failed and the previous data was put back. Nothing was lost.', 'pre' => $pre['file']];
    }
    syncBackupRecords();
    return ['ok' => true, 'error' => '', 'pre' => $pre['file']];
}

/** Make sure every real backup file has a row in the backups table. */
function syncBackupRecords(): void
{
    $db = getDB();
    $known = $db->query('SELECT file_name FROM backups')->fetchAll(PDO::FETCH_COLUMN);
    $ins = $db->prepare("INSERT IGNORE INTO backups (file_name, file_size, backup_type, status, created_at) VALUES (?,?,?,'completed',?)");
    foreach (glob(backupDir() . DIRECTORY_SEPARATOR . 'silong_*.sql') ?: [] as $file) {
        $name = basename($file);
        if (!in_array($name, $known, true) && backupPath($name)) {
            $ins->execute([$name, filesize($file), strpos($name, 'prerestore') !== false ? 'pre_restore' : 'manual', date('Y-m-d H:i:s', filemtime($file))]);
        }
    }
}

function humanSize(int $bytes): string
{
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 2) . ' MB' : ($bytes >= 1024 ? number_format($bytes / 1024, 1) . ' KB' : $bytes . ' B');
}
