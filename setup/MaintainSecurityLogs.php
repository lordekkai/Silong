<?php

if (PHP_SAPI !== 'cli') { exit(1); }

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

$key = getEncryptionKey();
if ($key === null) { fwrite(STDERR, "Security log archive stopped: encryption is not configured.\n"); exit(1); }
$archiveDir = silongPrivateDir() . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'archive';
if (!is_dir($archiveDir) && !@mkdir($archiveDir, 0700, true) && !is_dir($archiveDir)) { fwrite(STDERR, "Security log archive folder is unavailable.\n"); exit(1); }
$db = getDB();
$totals = ['audit_logs' => 0, 'login_attempts' => 0];

foreach (['audit_logs' => 365, 'login_attempts' => 180] as $table => $days) {
    while (true) {
        $db->beginTransaction();
        try {
            $rows = $db->query("SELECT * FROM `$table` WHERE " . ($table === 'audit_logs' ? 'created_at' : 'attempted_at') . " < (NOW() - INTERVAL $days DAY) ORDER BY id LIMIT 500 FOR UPDATE")->fetchAll();
            if (!$rows) { $db->commit(); break; }
            $plain = json_encode(['table' => $table, 'archived_at' => date('c'), 'rows' => $rows], JSON_THROW_ON_ERROR);
            $iv = random_bytes(AES_IV_BYTES); $tag = '';
            $ciphertext = openssl_encrypt($plain, AES_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', AES_TAG_BYTES);
            if ($ciphertext === false) { throw new RuntimeException('Archive encryption failed.'); }
            $envelope = json_encode(['version' => 1, 'iv' => base64_encode($iv), 'tag' => base64_encode($tag), 'data' => base64_encode($ciphertext)], JSON_THROW_ON_ERROR);
            $signature = hash_hmac('sha256', $envelope, hash_hkdf('sha256', $key, 32, 'SILONG security archive signing v1'));
            $name = $table . '_' . $rows[0]['id'] . '_' . $rows[count($rows) - 1]['id'] . '_' . bin2hex(random_bytes(4)) . '.json';
            $path = $archiveDir . DIRECTORY_SEPARATOR . $name;
            $tmp = $path . '.tmp';
            if (file_put_contents($tmp, json_encode(['archive' => $envelope, 'signature' => $signature], JSON_THROW_ON_ERROR), LOCK_EX) === false) { throw new RuntimeException('Archive file could not be written.'); }
            @chmod($tmp, 0600);
            $check = json_decode((string)file_get_contents($tmp), true, 512, JSON_THROW_ON_ERROR);
            if (!hash_equals($signature, hash_hmac('sha256', $check['archive'], hash_hkdf('sha256', $key, 32, 'SILONG security archive signing v1')))) { throw new RuntimeException('Archive integrity check failed.'); }
            $decoded = json_decode($check['archive'], true, 512, JSON_THROW_ON_ERROR);
            $verified = openssl_decrypt(base64_decode($decoded['data'], true), AES_CIPHER, $key, OPENSSL_RAW_DATA, base64_decode($decoded['iv'], true), base64_decode($decoded['tag'], true));
            $payload = json_decode((string)$verified, true, 512, JSON_THROW_ON_ERROR);
            if (count($payload['rows'] ?? []) !== count($rows)) { throw new RuntimeException('Archive record count did not verify.'); }
            if (!rename($tmp, $path)) { throw new RuntimeException('Verified archive could not be finalized.'); }
            $ids = array_column($rows, 'id');
            $delete = $db->prepare("DELETE FROM `$table` WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
            $delete->execute($ids);
            $db->commit();
            $totals[$table] += count($rows);
        } catch (Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            if (isset($tmp) && is_file($tmp)) { @unlink($tmp); }
            fwrite(STDERR, 'Security log archive stopped safely: ' . $e->getMessage() . "\n");
            exit(1);
        }
    }
}

fwrite(STDOUT, 'Archived and verified ' . $totals['audit_logs'] . ' audit event(s) and ' . $totals['login_attempts'] . " login attempt(s).\n");
