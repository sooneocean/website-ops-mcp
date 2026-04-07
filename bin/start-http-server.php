<?php

/**
 * HTTP MCP Server Launcher
 * Usage: php bin/start-http-server.php [host] [port]
 *
 * Starts PHP's built-in HTTP server for MCP protocol
 * Default: 127.0.0.1:8080
 */

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

$config = require_once $rootDir . '/config/mcp.php';
$mcpConfig = $config['mcp'];

$host = $GLOBALS['argv'][1] ?? $mcpConfig['host'];
$port = (int)($GLOBALS['argv'][2] ?? $mcpConfig['port']);

echo "[INFO] Starting HTTP MCP Server\n";
echo "[INFO] Host: $host\n";
echo "[INFO] Port: $port\n";
echo "[INFO] Router: {$rootDir}/bin/router.php\n";
echo "[INFO] Press Ctrl+C to stop\n\n";

// Start PHP built-in server with router
$command = "php -S {$host}:{$port} -t {$rootDir} {$rootDir}/bin/router.php";

passthru($command);
