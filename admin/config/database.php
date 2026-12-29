<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

$dbHost = hark_setting('HARK_DB_HOST', '127.0.0.1');
$dbPort = hark_setting('HARK_DB_PORT', '3306');
$dbName = hark_setting('HARK_DB_NAME', 'hark_angel');
$dbUser = hark_setting('HARK_DB_USER', 'root');
$dbPassword = hark_setting('HARK_DB_PASSWORD', '');

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $pdo->exec("SET time_zone = '+03:00'");
} catch (PDOException $exception) {
    http_response_code(500);
    exit('Database connection failed. Check the Hark Angel database settings.');
}
