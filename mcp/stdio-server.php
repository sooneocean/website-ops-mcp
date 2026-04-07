<?php

/**
 * STDIO MCP Server for local development
 * Usage: php mcp/stdio-server.php
 *
 * Reads JSON-RPC requests from STDIN, processes them, outputs responses to STDOUT
 * All logging goes to STDERR
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

$container = require_once $rootDir . '/src/bootstrap.php';

// Redirect all non-MCP output to STDERR
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    fwrite(STDERR, "[Error] $errstr in $errfile:$errline\n");
    return true;
});

try {
    fwrite(STDERR, "[INFO] STDIO MCP Server starting...\n");
    fwrite(STDERR, "[INFO] Reading from STDIN, writing to STDOUT\n");
    fwrite(STDERR, "[INFO] Tools: 10 | Resources: 5 | Prompts: 3\n");
    fwrite(STDERR, "[INFO] Ready to accept MCP requests\n");

    // Build MCP server with container services
    $mcpServer = new \App\Mcp\McpServer(
        new \App\Mcp\WebsiteOpsTools(
            $container->get('article_service'),
            $container->get('category_service'),
            $container->get('tag_library_service'),
            $container->get('seo_audit_service'),
            $container->get('infra_service'),
        ),
        new \App\Mcp\WebsiteOpsResources(
            $container->get('article_service'),
            $container->get('category_service'),
            $container->get('tag_library_service'),
            $container->get('seo_audit_service'),
        ),
        new \App\Mcp\WebsiteOpsPrompts(),
    );

    // Read requests from STDIN (one JSON request per line)
    while (true) {
        $line = fgets(STDIN);

        if ($line === false) {
            // EOF
            fwrite(STDERR, "[INFO] STDIN closed, shutting down\n");
            break;
        }

        $line = trim($line);
        if (empty($line)) {
            continue;
        }

        try {
            // Parse JSON-RPC request
            $request = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

            // Process request
            $response = $mcpServer->handleRequest($request);

            // Output response as JSON to STDOUT (required for MCP)
            fwrite(STDOUT, json_encode($response, JSON_UNESCAPED_SLASHES) . "\n");
            fflush(STDOUT);

            fwrite(STDERR, "[DEBUG] Processed: " . ($request['method'] ?? 'unknown') . "\n");
        } catch (JsonException $e) {
            fwrite(STDERR, "[ERROR] JSON parsing failed: " . $e->getMessage() . "\n");
            $error = [
                'jsonrpc' => '2.0',
                'error' => ['code' => -32700, 'message' => 'Parse error'],
                'id' => null,
            ];
            fwrite(STDOUT, json_encode($error) . "\n");
            fflush(STDOUT);
        } catch (Exception $e) {
            fwrite(STDERR, "[ERROR] Request processing error: " . $e->getMessage() . "\n");
            $error = [
                'jsonrpc' => '2.0',
                'error' => ['code' => -32603, 'message' => 'Internal error'],
                'id' => null,
            ];
            fwrite(STDOUT, json_encode($error) . "\n");
            fflush(STDOUT);
        }
    }

} catch (Exception $e) {
    fwrite(STDERR, "[FATAL] " . $e->getMessage() . "\n");
    exit(1);
}
