<?php

require_once dirname(__DIR__, 2) . '/env.php';
load_dotenv(dirname(__DIR__, 2));

return [
    'host'     => getenv('DB_HOST') ?: 'localhost',
    'port'     => (int) (getenv('DB_PORT') ?: 5432),
    'dbname'   => getenv('DB_NAME') ?: 'go_kantin',
    'user'     => getenv('DB_USER') ?: 'postgres',
    'password' => getenv('DB_PASS') ?: '',
];
