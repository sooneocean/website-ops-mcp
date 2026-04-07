<?php

/**
 * HTTP MCP Server for remote access via Nginx
 * Usage: php mcp/http-server.php
 *
 * Features:
 * - Listens on 127.0.0.1:8080 (internal only, Nginx proxies external requests)
 * - Bearer Token authentication required
 * - Stateless request handling (each request independent)
 * - Logging to STDERR, responses to stdout via HTTP
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

$container = require_once $rootDir . '/src/bootstrap.php';

// All non-HTTP output goes to STDERR
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    fwrite(STDERR, "[Error] $errstr in $errfile:$errline\n");
    return true;
});

// Simple HTTP server implementation using PHP's built-in server
try {
    $mcpConfig = $container->getConfig()['mcp'];
    $apiKey = $mcpConfig['api_key'];
    $host = $mcpConfig['host'];
    $port = $mcpConfig['port'];

    fwrite(STDERR, "[INFO] HTTP MCP Server starting...\n");
    fwrite(STDERR, "[INFO] Binding to {$host}:{$port}\n");
    fwrite(STDERR, "[INFO] Path prefix: /{$mcpConfig['path_prefix']}\n");
    fwrite(STDERR, "[INFO] Bearer Token authentication: enabled\n");
    fwrite(STDERR, "[INFO] Listening for connections...\n");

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

    // Create custom HTTP router
    $router = new class($mcpServer, $apiKey, $mcpConfig['path_prefix']) {
        public function __construct(
            private \App\Mcp\McpServer $mcpServer,
            private string $apiKey,
            private string $pathPrefix,
        ) {
        }

        public function route(): void
        {
            $method = $_SERVER['REQUEST_METHOD'];
            $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
            $pathPrefix = '/' . trim($this->pathPrefix, '/');

            // Check authorization
            if (!$this->validateAuth()) {
                $this->sendJsonResponse(['error' => 'Unauthorized'], 401);
                return;
            }

            // Route to MCP endpoints
            if (str_starts_with($path, $pathPrefix)) {
                $endpoint = substr($path, strlen($pathPrefix));
                $endpoint = trim($endpoint, '/');

                if (empty($endpoint)) {
                    $this->sendJsonResponse(['message' => 'MCP Server Ready']);
                    return;
                }

                // Parse endpoint and parameters
                $request = $this->parseRequest($endpoint, $method);

                if ($request === null) {
                    $this->sendJsonResponse(['error' => 'Invalid endpoint'], 400);
                    return;
                }

                // Process MCP request
                try {
                    $response = $this->mcpServer->handleRequest($request);
                    $this->sendJsonResponse($response);
                } catch (Exception $e) {
                    fwrite(STDERR, "[ERROR] " . $e->getMessage() . "\n");
                    $this->sendJsonResponse(['error' => $e->getMessage()], 500);
                }
                return;
            }

            $this->sendJsonResponse(['error' => 'Not found'], 404);
        }

        private function validateAuth(): bool
        {
            $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

            if (empty($authHeader)) {
                fwrite(STDERR, "[WARN] Missing Authorization header\n");
                return false;
            }

            if (!str_starts_with($authHeader, 'Bearer ')) {
                fwrite(STDERR, "[WARN] Invalid Authorization scheme\n");
                return false;
            }

            $token = substr($authHeader, 7);

            if ($token !== $this->apiKey) {
                fwrite(STDERR, "[WARN] Invalid Bearer token\n");
                return false;
            }

            return true;
        }

        private function parseRequest(string $endpoint, string $method): ?array
        {
            $parts = explode('/', $endpoint);
            $action = $parts[0] ?? null;

            return match ($action) {
                'initialize' => ['method' => 'initialize', 'params' => [], 'id' => 1],
                'tools' => match ($parts[1] ?? null) {
                    'list' => ['method' => 'tools/list', 'params' => [], 'id' => 1],
                    'call' => $this->parseJsonBody('tools/call'),
                    default => null,
                },
                'resources' => match ($parts[1] ?? null) {
                    'list' => ['method' => 'resources/list', 'params' => [], 'id' => 1],
                    'read' => $this->parseJsonBody('resources/read'),
                    default => null,
                },
                'prompts' => match ($parts[1] ?? null) {
                    'list' => ['method' => 'prompts/list', 'params' => [], 'id' => 1],
                    'get' => $this->parseJsonBody('prompts/get'),
                    default => null,
                },
                default => null,
            };
        }

        private function parseJsonBody(string $method): ?array
        {
            $body = file_get_contents('php://input');

            if (empty($body)) {
                return null;
            }

            try {
                $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                return [
                    'method' => $method,
                    'params' => $data,
                    'id' => 1,
                ];
            } catch (JsonException $e) {
                fwrite(STDERR, "[ERROR] JSON parse error: " . $e->getMessage() . "\n");
                return null;
            }
        }

        private function sendJsonResponse(array $data, int $status = 200): void
        {
            http_response_code($status);
            header('Content-Type: application/json');
            header('X-Content-Type-Options: nosniff');

            echo json_encode($data, JSON_UNESCAPED_SLASHES) . "\n";
        }
    };

    // Start router
    $router->route();

} catch (Exception $e) {
    fwrite(STDERR, "[FATAL] " . $e->getMessage() . "\n");
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]) . "\n";
    exit(1);
}
