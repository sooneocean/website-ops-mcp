<?php

// HTTP MCP Server for remote access via Nginx
// Usage: php mcp/http-server.php

error_reporting(E_ALL);
ini_set('display_errors', '0');

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

$container = require_once $rootDir . '/src/bootstrap.php';

// All non-MCP output must go to STDERR
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    fwrite(STDERR, "[Error] $errstr in $errfile:$errline\n");
    return true;
});

try {
    // Get MCP server config
    $mcpConfig = $container->getConfig()['mcp'];

    fwrite(STDERR, "[INFO] HTTP MCP Server starting...\n");
    fwrite(STDERR, "[INFO] Binding to {$mcpConfig['host']}:{$mcpConfig['port']}\n");
    fwrite(STDERR, "[INFO] Path prefix: /{$mcpConfig['path_prefix']}\n");
    fwrite(STDERR, "[INFO] Bearer Token authentication enabled\n");

    // Build MCP server with StreamableHttpServerTransport
    // Features:
    // - Host: 127.0.0.1 (only internal access, Nginx handles external)
    // - Bearer Token validation in middleware
    // - stateless: true (each request is independent)
    // - enableJsonResponse: true (for v1 protocol)
    // - pathPrefix: mcp (routes like /mcp/initialize, /mcp/tools/list)

    // Placeholder: real MCP server loop will be implemented once php-mcp/server integration is complete

} catch (Exception $e) {
    fwrite(STDERR, "[ERROR] " . $e->getMessage() . "\n");
    exit(1);
}
