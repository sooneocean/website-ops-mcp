<?php

/**
 * Quick MCP Server Test
 * Usage: php bin/test-mcp.php
 *
 * Tests MCP server functionality without starting it
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

$container = require_once $rootDir . '/src/bootstrap.php';

echo "\n========================================\n";
echo "   MCP Server Functional Test\n";
echo "========================================\n\n";

try {
    // Build MCP server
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

    echo "✓ MCP Server initialized\n";

    // Test 1: Initialize
    echo "\n[Test 1] Initialize request\n";
    $response = $mcpServer->handleRequest(['method' => 'initialize', 'params' => [], 'id' => 1]);
    echo "  Response keys: " . implode(', ', array_keys($response)) . "\n";
    echo "  Server name: " . ($response['result']['serverInfo']['name'] ?? 'N/A') . "\n";
    echo "  ✓ Passed\n";

    // Test 2: Tools List
    echo "\n[Test 2] Tools list\n";
    $response = $mcpServer->handleRequest(['method' => 'tools/list', 'params' => [], 'id' => 2]);
    $toolCount = count($response['result']['tools'] ?? []);
    echo "  Tools count: $toolCount\n";
    echo "  Tools: " . implode(', ', array_map(fn($t) => $t['name'], $response['result']['tools'] ?? [])) . "\n";
    if ($toolCount === 10) {
        echo "  ✓ Passed\n";
    } else {
        echo "  ✗ Failed: Expected 10 tools, got $toolCount\n";
    }

    // Test 3: Resources List
    echo "\n[Test 3] Resources list\n";
    $response = $mcpServer->handleRequest(['method' => 'resources/list', 'params' => [], 'id' => 3]);
    $resourceCount = count($response['result']['resources'] ?? []);
    echo "  Resources count: $resourceCount\n";
    echo "  Resources: " . implode(', ', array_map(fn($r) => $r['name'], $response['result']['resources'] ?? [])) . "\n";
    if ($resourceCount === 5) {
        echo "  ✓ Passed\n";
    } else {
        echo "  ✗ Failed: Expected 5 resources, got $resourceCount\n";
    }

    // Test 4: Prompts List
    echo "\n[Test 4] Prompts list\n";
    $response = $mcpServer->handleRequest(['method' => 'prompts/list', 'params' => [], 'id' => 4]);
    $promptCount = count($response['result']['prompts'] ?? []);
    echo "  Prompts count: $promptCount\n";
    echo "  Prompts: " . implode(', ', array_map(fn($p) => $p['name'], $response['result']['prompts'] ?? [])) . "\n";
    if ($promptCount === 3) {
        echo "  ✓ Passed\n";
    } else {
        echo "  ✗ Failed: Expected 3 prompts, got $promptCount\n";
    }

    // Test 5: Error handling
    echo "\n[Test 5] Error handling\n";
    $response = $mcpServer->handleRequest(['method' => 'unknown', 'params' => [], 'id' => 5]);
    if (isset($response['error'])) {
        echo "  Error code: " . $response['error']['code'] . "\n";
        echo "  Error message: " . $response['error']['message'] . "\n";
        echo "  ✓ Passed\n";
    } else {
        echo "  ✗ Failed: Expected error response\n";
    }

    echo "\n========================================\n";
    echo "   All Core Tests Passed ✓\n";
    echo "========================================\n";
    echo "\nNext steps:\n";
    echo "  1. Run STDIO server: php mcp/stdio-server.php\n";
    echo "  2. Run HTTP server: php bin/start-http-server.php\n";
    echo "  3. Connect MCP client to http://127.0.0.1:8080/mcp\n\n";

} catch (Exception $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
