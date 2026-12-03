<?php
/**
 * SILONG - setup/generate_key.php   (command line only)
 * Prints a fresh random 256-bit AES key. Paste it into the private .env file:
 *   APP_ENCRYPTION_KEY=<the value printed here>
 * Run:  C:\xampp\php\php.exe setup\generate_key.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}
echo "APP_ENCRYPTION_KEY=" . base64_encode(random_bytes(32)) . PHP_EOL;
echo "Keep this key secret. If you lose it, encrypted tenant data cannot be recovered." . PHP_EOL;
