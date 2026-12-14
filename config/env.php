<?php









if (!defined('SILONG_ROOT')) {
    define('SILONG_ROOT', dirname(__DIR__));
}


function silongPrivateDir(): string
{
    $custom = getenv('SILONG_PRIVATE_DIR');
    if ($custom) {
        return rtrim($custom, '/\\');
    }

    return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'silong_private';
}


function silongEnvFile(): string
{
    $custom = getenv('SILONG_ENV_FILE');
    return $custom ? $custom : silongPrivateDir() . DIRECTORY_SEPARATOR . '.env';
}





function env(string $key, ?string $default = null): ?string
{
    static $values = null;

    if ($values === null) {
        $values = [];
        $file = silongEnvFile();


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
