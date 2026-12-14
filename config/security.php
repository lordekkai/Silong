<?php













require_once __DIR__ . '/env.php';

const AES_CIPHER    = 'aes-256-gcm';
const AES_IV_BYTES  = 12;
const AES_TAG_BYTES = 16;


function getEncryptionKey(): ?string
{
    $encoded = env('APP_ENCRYPTION_KEY');
    if (!$encoded) {
        return null;
    }
    $key = base64_decode($encoded, true);
    return ($key !== false && strlen($key) === 32) ? $key : null;
}


function isEncryptionConfigured(): bool
{
    return extension_loaded('openssl')
        && in_array(AES_CIPHER, openssl_get_cipher_methods(), true)
        && getEncryptionKey() !== null;
}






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
