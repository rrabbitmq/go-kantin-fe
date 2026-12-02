<?php

require_once dirname(__DIR__, 2) . '/env.php';
load_dotenv(dirname(__DIR__, 2));

function getConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?:'aws-1-ap-northeast-1.pooler.supabase.com';
    $port = getenv('DB_PORT') ?: 6543;
    $db = getenv('DB_NAME') ?: 'postgres';
    $user = getenv('DB_USER') ?: 'postgres.ufgmjxhnrbfdeqypmisb';
    $pass = getenv('DB_PASS') ?: 'Go-Kantin"2026"';

    $dsn = "pgsql:host={$host}; port={$port}; dbname={$db}; sslmode=require";
    $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
 
    return $pdo;
}
