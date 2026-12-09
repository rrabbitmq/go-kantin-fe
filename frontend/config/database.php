<?php

$envDir = is_file(dirname(__DIR__) . '/env.php') ? dirname(__DIR__) : dirname(__DIR__, 2);
require_once $envDir . '/env.php';
load_dotenv($envDir);

return [
    'host'     => getenv('DB_HOST') ?: 'localhost',
    'port'     => (int) (getenv('DB_PORT') ?: 5432),
    'dbname'   => getenv('DB_NAME') ?: 'go_kantin',
    'user'     => getenv('DB_USER') ?: 'postgres',
    'password' => getenv('DB_PASS') ?: '',
];
