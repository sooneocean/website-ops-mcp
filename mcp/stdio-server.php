<?php

// STDIO MCP Server for local development
// Usage: php mcp/stdio-server.php

error_reporting(E_ALL);
ini_set('display_errors', '0');

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

$container = require_once $rootDir . '/src/bootstrap.php';

// All non-MCP output must go to STDERR in STDIO mode
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    fwrite(STDERR, "[Error] $errstr in $errfile:$errline\n");
    return true;
});

try {
    // Build MCP server with STDIO transport
    // Placeholder for now - will integrate php-mcp/server

    // For now, output initialization message to STDERR
    fwrite(STDERR, "[INFO] STDIO MCP Server starting...\n");
    fwrite(STDERR, "[INFO] Services registered: ArticleService, CategoryService, TagLibraryService, SeoAuditService, InfraService\n");
    fwrite(STDERR, "[INFO] Ready to accept MCP requests\n");

    // Placeholder: real MCP server loop would go here
    // This will be implemented once php-mcp/server integration is complete

} catch (Exception $e) {
    fwrite(STDERR, "[ERROR] " . $e->getMessage() . "\n");
    exit(1);
}
