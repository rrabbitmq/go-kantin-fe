<?php

require_once dirname(__DIR__, 2) . '/env.php';
load_dotenv(dirname(__DIR__, 2));

function getConnection(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

     $required = [
        'DB_HOST',
        'DB_PORT',
        'DB_NAME',
        'DB_USER',
        'DB_PASS'
    ];

    foreach ($required as $key) {
        if (getenv($key) === false || getenv($key) === '') {
            throw new RuntimeException(
                "Environment variable {$key} belum diatur."
            );
        }
    }

    $host = getenv('DB_HOST');
    $port = getenv('DB_PORT');
    $db = getenv('DB_NAME');
    $user = getenv('DB_USER');
    $pass = getenv('DB_PASS');

    $dsn = "pgsql:host={$host}; port={$port}; dbname={$db}; sslmode=require";
    $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
 
    return $pdo;
}
