<?php

/**
 * HTTP Router for PHP Built-in Server
 * Used by: php -S host:port router.php
 *
 * Routes MCP requests to the MCP handler
 */

$rootDir = dirname(dirname(__FILE__));

// Serve static files if they exist
if (is_file($rootDir . $_SERVER['REQUEST_URI'])) {
    return false; // Let PHP's built-in server handle static files
}

// Route all MCP requests through the MCP handler
require_once $rootDir . '/mcp/handler.php';
