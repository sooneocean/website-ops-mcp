<?php

/**
 * MCP HTTP Request Handler
 * Handles JSON-RPC 2.0 requests over HTTP
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

$rootDir = dirname(dirname(__FILE__));

try {
    require_once $rootDir . '/vendor/autoload.php';
    $container = require_once $rootDir . '/src/bootstrap.php';

    // Get configuration
    $mcpConfig = $container->getConfig()['mcp'];
    $apiKey = $mcpConfig['api_key'];
    $pathPrefix = '/' . trim($mcpConfig['path_prefix'], '/');

    // Parse request
    $method = $_SERVER['REQUEST_METHOD'];
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

    // Check if this is an MCP request
    if (!str_starts_with($path, $pathPrefix)) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Not found']);
        exit;
    }

    // Validate authorization
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (empty($authHeader) || !str_starts_with($authHeader, 'Bearer ')) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }

    $token = substr($authHeader, 7);
    if ($token !== $apiKey) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Invalid token']);
        exit;
    }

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

    // Parse MCP request
    $endpoint = substr($path, strlen($pathPrefix));
    $endpoint = trim($endpoint, '/');
    $parts = explode('/', $endpoint);

    // Build request based on endpoint
    $request = null;

    if ($endpoint === 'initialize' || $endpoint === '') {
        $request = ['method' => 'initialize', 'params' => [], 'id' => 1];
    } elseif ($parts[0] === 'tools') {
        if ($parts[1] === 'list') {
            $request = ['method' => 'tools/list', 'params' => [], 'id' => 1];
        } elseif ($parts[1] === 'call') {
            $body = file_get_contents('php://input');
            $data = json_decode($body, true);
            $request = [
                'method' => 'tools/call',
                'params' => $data,
                'id' => 1,
            ];
        }
    } elseif ($parts[0] === 'resources') {
        if ($parts[1] === 'list') {
            $request = ['method' => 'resources/list', 'params' => [], 'id' => 1];
        } elseif ($parts[1] === 'read') {
            $body = file_get_contents('php://input');
            $data = json_decode($body, true);
            $request = [
                'method' => 'resources/read',
                'params' => $data,
                'id' => 1,
            ];
        }
    } elseif ($parts[0] === 'prompts') {
        if ($parts[1] === 'list') {
            $request = ['method' => 'prompts/list', 'params' => [], 'id' => 1];
        } elseif ($parts[1] === 'get') {
            $body = file_get_contents('php://input');
            $data = json_decode($body, true);
            $request = [
                'method' => 'prompts/get',
                'params' => $data,
                'id' => 1,
            ];
        }
    }

    if ($request === null) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Invalid endpoint']);
        exit;
    }

    // Process request
    $response = $mcpServer->handleRequest($request);

    // Send response
    http_response_code(200);
    header('Content-Type: application/json');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($response, JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    error_log('[MCP Handler Error] ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Internal server error']);
    exit(1);
}
