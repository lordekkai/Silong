<?php

if (PHP_SAPI !== 'cli') { exit(1); }

define('SILONG_BOOTSTRAPPED', true);
require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/BackupLib.php';

function rotateValues(string $list): array
{
    $values = [];
    $start = 0;
    $quoted = false;
    $length = strlen($list);
    for ($i = 0; $i < $length; $i++) {
        if ($quoted) {
            if ($list[$i] === '\\') { $i++; }
            elseif ($list[$i] === "'") {
                if (($list[$i + 1] ?? '') === "'") { $i++; } else { $quoted = false; }
            }
        } elseif ($list[$i] === "'") { $quoted = true; }
        elseif ($list[$i] === ',') { $values[] = trim(substr($list, $start, $i - $start)); $start = $i + 1; }
    }
    if ($quoted) { throw new RuntimeException('Malformed backup row.'); }
    $values[] = trim(substr($list, $start));
    return $values;
}

function rotateTenantBackupRows(string $content, string $oldKey, string $newKey): string
{
    return preg_replace_callback('/^INSERT INTO `tenants` \(([^\n]+)\) VALUES \((.*)\);$/m',
        function (array $match) use ($oldKey, $newKey): string {
            preg_match_all('/`([a-zA-Z0-9_]+)`/', $match[1], $columnMatches);
            $columns = $columnMatches[1];
            $values = rotateValues($match[2]);
            if (count($columns) !== count($values)) { throw new RuntimeException('Backup tenant row did not match its columns.'); }
            $indexes = array_flip($columns);
            foreach (['emergency_contact_enc', 'emergency_contact_iv', 'emergency_contact_tag'] as $column) {
                if (!isset($indexes[$column])) { throw new RuntimeException('Backup is missing encrypted tenant fields.'); }
            }
            $ci = $indexes['emergency_contact_enc']; $ii = $indexes['emergency_contact_iv']; $ti = $indexes['emergency_contact_tag'];
            if ($values[$ci] === 'NULL' && $values[$ii] === 'NULL' && $values[$ti] === 'NULL') { return $match[0]; }
            $binary = [];
            foreach ([$ci, $ii, $ti] as $index) {
                if (!preg_match('/^0x([a-f0-9]*)$/i', $values[$index], $hex)) { throw new RuntimeException('Backup contains an unsupported encrypted field.'); }
                $binary[] = hex2bin($hex[1]);
            }
            $plain = openssl_decrypt($binary[0], AES_CIPHER, $oldKey, OPENSSL_RAW_DATA, $binary[1], $binary[2]);
            if ($plain === false) { throw new RuntimeException('An existing backup contact could not be decrypted.'); }
            $iv = random_bytes(AES_IV_BYTES); $tag = '';
            $ciphertext = openssl_encrypt($plain, AES_CIPHER, $newKey, OPENSSL_RAW_DATA, $iv, $tag, '', AES_TAG_BYTES);
            if ($ciphertext === false) { throw new RuntimeException('A backup contact could not be re-encrypted.'); }
            $values[$ci] = '0x' . bin2hex($ciphertext);
            $values[$ii] = '0x' . bin2hex($iv);
            $values[$ti] = '0x' . bin2hex($tag);
            return 'INSERT INTO `tenants` (' . $match[1] . ') VALUES (' . implode(',', $values) . ');';
        }, $content);
}

function writeEnvKey(string $path, string $encoded): void
{
    $raw = file_get_contents($path);
    if ($raw === false || !preg_match('/^APP_ENCRYPTION_KEY=.*$/m', $raw)) { throw new RuntimeException('The private environment file is missing APP_ENCRYPTION_KEY.'); }
    $updated = preg_replace('/^APP_ENCRYPTION_KEY=.*$/m', 'APP_ENCRYPTION_KEY=' . $encoded, $raw, 1);
    $temporary = $path . '.rotate';
    if (file_put_contents($temporary, $updated, LOCK_EX) === false) { throw new RuntimeException('Could not stage the new encryption key.'); }
    @chmod($temporary, 0600);
    if (!rename($temporary, $path)) { @unlink($temporary); throw new RuntimeException('Could not save the new encryption key.'); }
}

$oldKey = getEncryptionKey();
$envPath = silongEnvFile();
if ($oldKey === null || !is_file($envPath)) { fwrite(STDERR, "Rotation stopped: encryption key or private environment file is unavailable.\n"); exit(1); }
$newKey = random_bytes(32);
$newEncoded = base64_encode($newKey);
$db = getDB();
$backupDir = backupDir();
$files = glob($backupDir . DIRECTORY_SEPARATOR . 'silong_*.sql') ?: [];
$staged = []; $renamed = []; $oldEnv = file_get_contents($envPath);

try {
    $safety = createBackup('pre_restore', null);
    if (!$safety['ok']) { throw new RuntimeException('Could not create the required safety backup.'); }
    $files = glob($backupDir . DIRECTORY_SEPARATOR . 'silong_*.sql') ?: [];
    foreach ($files as $path) {
        $raw = file_get_contents($path);
        $marker = strrpos($raw, '-- HMAC: ');
        if ($raw === false || $marker === false) { throw new RuntimeException('An existing backup is incomplete.'); }
        $signature = trim(substr($raw, $marker + 9));
        $body = substr($raw, 0, $marker);
        $oldValid = hash_equals(hash_hmac('sha256', $body, $oldKey), $signature);
        $newFormatValid = hash_equals(hash_hmac('sha256', $body, hash_hkdf('sha256', $oldKey, 32, 'SILONG backup signing v1')), $signature);
        if (!$oldValid && !$newFormatValid) { throw new RuntimeException('An existing backup failed its integrity check.'); }
        $body = rotateTenantBackupRows($body, $oldKey, $newKey);
        $signed = $body . '-- HMAC: ' . hash_hmac('sha256', $body, hash_hkdf('sha256', $newKey, 32, 'SILONG backup signing v1')) . "\n";
        $temp = $path . '.rotate';
        if (file_put_contents($temp, $signed, LOCK_EX) === false) { throw new RuntimeException('Could not stage a rotated backup.'); }
        @chmod($temp, 0600);
        $staged[$path] = $temp;
    }

    $db->beginTransaction();
    $rows = $db->query('SELECT id, emergency_contact_enc, emergency_contact_iv, emergency_contact_tag FROM tenants WHERE emergency_contact_enc IS NOT NULL OR emergency_contact_iv IS NOT NULL OR emergency_contact_tag IS NOT NULL')->fetchAll();
    $update = $db->prepare('UPDATE tenants SET emergency_contact_enc = ?, emergency_contact_iv = ?, emergency_contact_tag = ? WHERE id = ?');
    foreach ($rows as $row) {
        $plain = openssl_decrypt($row['emergency_contact_enc'], AES_CIPHER, $oldKey, OPENSSL_RAW_DATA, $row['emergency_contact_iv'], $row['emergency_contact_tag']);
        if ($plain === false) { throw new RuntimeException('A live tenant contact could not be decrypted.'); }
        $iv = random_bytes(AES_IV_BYTES); $tag = '';
        $ciphertext = openssl_encrypt($plain, AES_CIPHER, $newKey, OPENSSL_RAW_DATA, $iv, $tag, '', AES_TAG_BYTES);
        if ($ciphertext === false) { throw new RuntimeException('A live tenant contact could not be re-encrypted.'); }
        $update->execute([$ciphertext, $iv, $tag, $row['id']]);
    }
    foreach ($staged as $path => $temp) {
        $old = $path . '.before-rotation';
        if (!rename($path, $old)) { throw new RuntimeException('Could not preserve an existing backup during rotation.'); }
        $renamed[$path] = $old;
        if (!rename($temp, $path)) { throw new RuntimeException('Could not replace a backup during rotation.'); }
    }
    writeEnvKey($envPath, $newEncoded);
    if ($renamed) {
        $sizes = $db->prepare('UPDATE backups SET file_size = ? WHERE file_name = ?');
        foreach (array_keys($renamed) as $path) { $sizes->execute([filesize($path), basename($path)]); }
    }
    $db->commit();
    foreach ($renamed as $old) { @unlink($old); }
    fwrite(STDOUT, 'Encryption key rotated; ' . count($rows) . ' tenant contact(s) and ' . count($staged) . " backup(s) migrated.\n");
} catch (Throwable $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    foreach ($staged as $temp) { if (is_file($temp)) { @unlink($temp); } }
    foreach ($renamed as $path => $old) {
        if (is_file($path)) { @unlink($path); }
        if (is_file($old)) { @rename($old, $path); }
    }
    if (is_string($oldEnv)) { file_put_contents($envPath, $oldEnv, LOCK_EX); @chmod($envPath, 0600); }
    fwrite(STDERR, 'Rotation stopped safely: ' . $e->getMessage() . "\n");
    exit(1);
}
