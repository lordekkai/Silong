<?php





require_once __DIR__ . '/env.php';

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $host = env('DB_HOST', '127.0.0.1');
    $name = env('DB_NAME', 'silong_db');
    $user = env('DB_USER', 'root');
    $pass = env('DB_PASS', '');
    $dsn  = "mysql:host=$host;dbname=$name;charset=utf8mb4";

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ]);
        $pdo->exec("SET time_zone = '+08:00'");
    } catch (PDOException $e) {

        logSystemError('Database connection failed: ' . $e->getMessage());
        http_response_code(500);
        exit('SILONG could not connect to the database. Please contact the administrator.');
    }
    return $pdo;
}


function logSystemError(string $message): void
{
    $dir = silongPrivateDir() . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    @file_put_contents($dir . DIRECTORY_SEPARATOR . 'error.log',
        '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL, FILE_APPEND);
}
