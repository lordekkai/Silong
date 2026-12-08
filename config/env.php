<?php
/**
 * SILONG - config/env.php
 * Loads secrets (DB password, AES key) from a PRIVATE .env file that lives
 * OUTSIDE the public web folder (htdocs), so the browser can never reach it.
 *
 * Default location (XAMPP on Windows):  C:\xampp\silong_private\.env
 * Override with the SILONG_ENV_FILE environment variable if you move it.
 */

if (!defined('SILONG_ROOT')) {
    define('SILONG_ROOT', dirname(__DIR__));          // ...\htdocs\silong
}

/** Folder for secrets, backups and logs: one level above htdocs. */
function silongPrivateDir(): string
{
    $custom = getenv('SILONG_PRIVATE_DIR');          // optional override
    if ($custom) {
        return rtrim($custom, '/\\');
    }
    // C:\xampp\htdocs\silong\config -> go up 3 levels -> C:\xampp
    return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'silong_private';
}

/** Full path of the .env file. */
function silongEnvFile(): string
{
    $custom = getenv('SILONG_ENV_FILE');
    return $custom ? $custom : silongPrivateDir() . DIRECTORY_SEPARATOR . '.env';
}

/**
 * Read a value from the .env file (KEY=value per line, # = comment).
 * The file is parsed only once per request.
 */
function env(string $key, ?string $default = null): ?string
{
    static $values = null;

    if ($values === null) {
        $values = [];
        $file = silongEnvFile();
        // Attempt the read directly: PHP's is_readable() can report false for
        // accessible Windows files under some XAMPP/CLI configurations.
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines !== false) {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $values[trim($k)] = trim($v, " \t\"'");
            }
        }
    }
    return $values[$key] ?? $default;
}
