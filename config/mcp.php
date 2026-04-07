<?php

return [
    'db' => [
        'dsn' => getenv('DB_DSN') ?: 'mysql:host=127.0.0.1;dbname=yourdb;charset=utf8mb4',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: 'secret',
        'options' => [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ],
    ],
    'mcp' => [
        'api_key' => getenv('MCP_API_KEY') ?: 'replace-with-strong-secret',
        'host' => getenv('MCP_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('MCP_PORT') ?: 8080),
        'path_prefix' => getenv('MCP_PATH_PREFIX') ?: 'mcp',
    ],
];
