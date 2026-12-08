<?php
/**
 * SILONG - setup/CheckSetup.php   (command line only)
 * Verifies that SILONG is installed correctly (PHP, key, database, encryption).
 * Run:  C:\xampp\php\php.exe setup\CheckSetup.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

$failed = 0;
function check(string $label, bool $ok, string $hint = ''): void
{
    global $failed;
    echo ($ok ? '[ OK ] ' : '[FAIL] ') . $label . ($ok || $hint === '' ? '' : "  -> $hint") . PHP_EOL;
    if (!$ok) { $failed++; }
}

check('PHP 8.0 or newer (' . PHP_VERSION . ')', version_compare(PHP_VERSION, '8.0.0', '>='));
check('PDO MySQL extension', extension_loaded('pdo_mysql'), 'enable extension=pdo_mysql in php.ini');
check('OpenSSL extension', extension_loaded('openssl'), 'enable extension=openssl in php.ini');
$envFileFound = is_file(silongEnvFile()) && @file_get_contents(silongEnvFile()) !== false;
check('.env file found outside htdocs', $envFileFound, 'create ' . silongEnvFile());
check('AES-256-GCM key configured', isEncryptionConfigured(), 'run setup/GenerateKey.php and paste into .env');

// AES round trip + tamper test
if (isEncryptionConfigured()) {
    $enc = encryptData('09000000000');
    check('AES round trip (encrypt then decrypt)', decryptData($enc) === '09000000000');
    $bad = $enc; $bad['ciphertext'][0] = chr(ord($bad['ciphertext'][0]) ^ 1);
    check('Tampered data is rejected by the GCM tag', decryptData($bad) === null);
    $enc2 = encryptData('09000000000');
    check('Same text gives different ciphertext (random IV)', $enc['ciphertext'] !== $enc2['ciphertext']);
}

try {
    $db = getDB();
    check('Database connection (silong_db)', true);
    $tables = ['users','rooms','tenants','bills','payments','audit_logs','security_alerts',
               'login_attempts','system_settings','backups','notifications'];
    $have = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) {
        check("Table $t exists", in_array($t, $have, true), 'import database.sql');
    }
    $hashes = $db->query("SELECT COUNT(*) FROM users WHERE password_hash NOT LIKE '\$2y\$%'")->fetchColumn();
    check('All passwords are bcrypt hashes', (int)$hashes === 0);
    $admins = $db->query("SELECT COUNT(*) FROM users WHERE role='admin' AND status='active'")->fetchColumn();
    check('At least one active administrator', (int)$admins >= 1);
    $plain = $db->query("SELECT COUNT(*) FROM tenants WHERE emergency_contact_enc IS NULL")->fetchColumn();
    check('Tenant emergency contacts are encrypted', (int)$plain === 0, 'run setup/EncryptDemoData.php after the seed');
} catch (Throwable $e) {
    check('Database connection (silong_db)', false, 'check DB_* values in .env and that MySQL is running');
}

$backupDir = silongPrivateDir() . DIRECTORY_SEPARATOR . 'backups';
if (!is_dir($backupDir)) { @mkdir($backupDir, 0700, true); }
check('Private backup folder is writable', is_dir($backupDir) && is_writable($backupDir), $backupDir);

echo PHP_EOL . ($failed === 0 ? 'All checks passed. SILONG is ready.' : "$failed check(s) failed.") . PHP_EOL;
exit($failed === 0 ? 0 : 1);
