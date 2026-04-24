<?php

/**
 * Database Migration Runner
 * Usage: php database/migrate.php
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

$config = require_once $rootDir . '/config/mcp.php';

try {
    // Connect to database
    $pdo = new PDO(
        $config['db']['dsn'],
        $config['db']['user'],
        $config['db']['pass'],
        $config['db']['options']
    );

    echo "[INFO] Connected to database\n";

    // Read and execute all migration files
    $migrationsDir = __DIR__ . '/migrations';
    $migrationFiles = glob($migrationsDir . '/*.sql');

    if (empty($migrationFiles)) {
        echo "[WARNING] No migration files found in $migrationsDir\n";
        exit(1);
    }

    sort($migrationFiles); // Execute in order

    foreach ($migrationFiles as $file) {
        echo "[RUN] Executing " . basename($file) . "\n";

        $sql = file_get_contents($file);

        // Strip SQL line comments (-- ...) before splitting, so that leading
        // file-level comments don't cause the first statement chunk to be
        // filtered out as a whole-block comment.
        $sqlNoComments = preg_replace('/^\s*--[^\n]*\n/m', '', $sql);

        // Split by semicolon for multiple statements
        $statements = array_filter(
            array_map('trim', explode(';', $sqlNoComments)),
            fn($s) => !empty($s) && !str_starts_with($s, '--')
        );

        foreach ($statements as $statement) {
            if (!empty(trim($statement))) {
                $pdo->exec($statement);
                echo "  ✓ " . substr($statement, 0, 60) . "...\n";
            }
        }
    }

    echo "\n[SUCCESS] All migrations completed\n";

} catch (Exception $e) {
    echo "[ERROR] " . $e->getMessage() . "\n";
    exit(1);
}
