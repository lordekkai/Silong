<?php
/**
 * SILONG - config/security.php
 * AES-256-GCM encryption helpers (Security Feature 06).
 * Later phases add password policy and session settings to this file.
 *
 * HOW IT WORKS (for the defense):
 *  - AES-256-GCM is "authenticated encryption": it hides the data AND detects
 *    any tampering through a 16-byte authentication tag.
 *  - A NEW random 12-byte IV is generated for every encryption, so the same
 *    phone number never produces the same ciphertext twice.
 *  - The key lives in the private .env file (APP_ENCRYPTION_KEY), never in the
 *    database, never in JavaScript, never in the public web folder.
 */
require_once __DIR__ . '/env.php';

const AES_CIPHER    = 'aes-256-gcm';
const AES_IV_BYTES  = 12;     // recommended IV size for GCM
const AES_TAG_BYTES = 16;

/** Return the raw 32-byte key, or null when it is missing/invalid. */
function getEncryptionKey(): ?string
{
    $encoded = env('APP_ENCRYPTION_KEY');
    if (!$encoded) {
        return null;
    }
    $key = base64_decode($encoded, true);
    return ($key !== false && strlen($key) === 32) ? $key : null;
}

/** True only when OpenSSL supports GCM AND a valid key is configured. */
function isEncryptionConfigured(): bool
{
    return extension_loaded('openssl')
        && in_array(AES_CIPHER, openssl_get_cipher_methods(), true)
        && getEncryptionKey() !== null;
}

/**
 * Encrypt text. Returns ['ciphertext' => raw, 'iv' => raw, 'tag' => raw]
 * (store each in its own VARBINARY column) or null for empty input.
 * Throws RuntimeException if encryption is not configured.
 */
function encryptData(?string $plaintext): ?array
{
    if ($plaintext === null || $plaintext === '') {
        return null;
    }
    $key = getEncryptionKey();
    if ($key === null) {
        throw new RuntimeException('Encryption key is not configured.');
    }
    $iv  = random_bytes(AES_IV_BYTES);
    $tag = '';
    $ciphertext = openssl_encrypt($plaintext, AES_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', AES_TAG_BYTES);
    if ($ciphertext === false) {
        throw new RuntimeException('Encryption failed.');
    }
    return ['ciphertext' => $ciphertext, 'iv' => $iv, 'tag' => $tag];
}

/**
 * Decrypt the array made by encryptData(). Returns the plain text, or null
 * when data is missing, the key is wrong, or the data was tampered with
 * (the GCM tag check fails).
 */
function decryptData(?array $encryptedData): ?string
{
    if (!$encryptedData || empty($encryptedData['ciphertext']) || empty($encryptedData['iv']) || empty($encryptedData['tag'])) {
        return null;
    }
    $key = getEncryptionKey();
    if ($key === null) {
        return null;
    }
    $plain = openssl_decrypt($encryptedData['ciphertext'], AES_CIPHER, $key, OPENSSL_RAW_DATA,
                             $encryptedData['iv'], $encryptedData['tag']);
    return $plain === false ? null : $plain;
}
