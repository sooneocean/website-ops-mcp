<?php

namespace App\Mcp;

use Exception;
use RuntimeException;

/**
 * MCP (Model Context Protocol) Server Core
 * Implements JSON-RPC 2.0 based MCP protocol
 */
class McpServer
{
    private int $requestId = 0;

    public function __construct(
        private WebsiteOpsTools $tools,
        private WebsiteOpsResources $resources,
        private WebsiteOpsPrompts $prompts,
    ) {
    }

    /**
     * Process incoming MCP request
     */
    public function handleRequest(array $request): array
    {
        try {
            $method = $request['method'] ?? null;
            $params = $request['params'] ?? [];
            $id = $request['id'] ?? null;

            if (!$method) {
                return $this->errorResponse('Invalid request: missing method', $id);
            }

            $response = match ($method) {
                'initialize' => $this->handleInitialize($params),
                'tools/list' => $this->handleToolsList(),
                'tools/call' => $this->handleToolCall($params),
                'resources/list' => $this->handleResourcesList(),
                'resources/read' => $this->handleResourceRead($params),
                'prompts/list' => $this->handlePromptsList(),
                'prompts/get' => $this->handlePromptsGet($params),
                default => $this->errorResponse("Unknown method: $method", $id),
            };

            // Wrap response with JSON-RPC envelope
            if (isset($id)) {
                $response['id'] = $id;
            }
            $response['jsonrpc'] = '2.0';

            return $response;
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Initialize MCP session
     */
    private function handleInitialize(array $params): array
    {
        return [
            'result' => [
                'protocolVersion' => '2024-11-05',
                'capabilities' => [
                    'tools' => [],
                    'resources' => [],
                    'prompts' => [],
                ],
                'serverInfo' => [
                    'name' => 'Website Operations MCP Server',
                    'version' => '1.0.0',
                ],
            ],
        ];
    }

    /**
     * List available tools
     */
    private function handleToolsList(): array
    {
        $tools = WebsiteOpsTools::getToolDefinitions();

        return [
            'result' => [
                'tools' => array_map(fn($tool) => [
                    'name' => $tool['name'],
                    'description' => $tool['description'],
                    'inputSchema' => $tool['inputSchema'] ?? ['type' => 'object'],
                ], $tools),
            ],
        ];
    }

    /**
     * Call a tool
     */
    private function handleToolCall(array $params): array
    {
        $toolName = $params['name'] ?? null;
        $toolParams = $params['arguments'] ?? [];

        if (!$toolName) {
            return $this->errorResponse('Missing tool name');
        }

        try {
            // Convert snake_case to camelCase method name
            $methodName = $this->snakeToCamel($toolName);

            if (!method_exists($this->tools, $methodName)) {
                return $this->errorResponse("Tool not found: $toolName");
            }

            // Call tool method with parameters spread
            $result = $this->tools->$methodName(...$this->extractParams($toolParams));

            return [
                'result' => [
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => json_encode($result, JSON_PRETTY_PRINT),
                        ],
                    ],
                    'isError' => !($result['ok'] ?? false),
                ],
            ];
        } catch (Exception $e) {
            return $this->errorResponse("Tool error: " . $e->getMessage());
        }
    }

    /**
     * List available resources
     */
    private function handleResourcesList(): array
    {
        $resources = WebsiteOpsResources::getResourceDefinitions();

        return [
            'result' => [
                'resources' => array_map(fn($resource) => [
                    'uri' => $resource['uri'],
                    'name' => $resource['name'],
                    'description' => $resource['description'],
                    'mimeType' => $resource['mimeType'],
                ], $resources),
            ],
        ];
    }

    /**
     * Read a resource
     */
    private function handleResourceRead(array $params): array
    {
        $uri = $params['uri'] ?? null;

        if (!$uri) {
            return $this->errorResponse('Missing resource URI');
        }

        try {
            $result = $this->readResource($uri);

            return [
                'result' => [
                    'contents' => [
                        [
                            'uri' => $uri,
                            'mimeType' => 'application/json',
                            'text' => json_encode($result, JSON_PRETTY_PRINT),
                        ],
                    ],
                ],
            ];
        } catch (Exception $e) {
            return $this->errorResponse("Resource error: " . $e->getMessage());
        }
    }

    /**
     * List available prompts
     */
    private function handlePromptsList(): array
    {
        $prompts = WebsiteOpsPrompts::getPromptDefinitions();

        return [
            'result' => [
                'prompts' => array_map(fn($prompt) => [
                    'name' => $prompt['name'],
                    'description' => $prompt['description'],
                    'arguments' => $prompt['arguments'] ?? [],
                ], $prompts),
            ],
        ];
    }

    /**
     * Get a specific prompt
     */
    private function handlePromptsGet(array $params): array
    {
        $promptName = $params['name'] ?? null;

        if (!$promptName) {
            return $this->errorResponse('Missing prompt name');
        }

        try {
            // Convert snake_case to static method name
            $methodName = $this->snakeToCamel($promptName);

            if (!method_exists(WebsiteOpsPrompts::class, $methodName)) {
                return $this->errorResponse("Prompt not found: $promptName");
            }

            $template = call_user_func([WebsiteOpsPrompts::class, $methodName]);

            return [
                'result' => [
                    'description' => "Prompt template: $promptName",
                    'arguments' => $params['arguments'] ?? [],
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => $template,
                        ],
                    ],
                ],
            ];
        } catch (Exception $e) {
            return $this->errorResponse("Prompt error: " . $e->getMessage());
        }
    }

    /**
     * Read resource by URI pattern matching
     */
    private function readResource(string $uri): array
    {
        // Parse ops:// URI scheme
        if (!str_starts_with($uri, 'ops://')) {
            throw new RuntimeException("Invalid resource URI: $uri");
        }

        $path = substr($uri, 6); // Remove 'ops://'
        $parts = explode('/', $path);

        // Route to appropriate handler
        if ($parts[0] === 'dashboard' && $parts[1] === 'content-health') {
            return $this->resources->getDashboardContentHealth();
        }

        if ($parts[0] === 'taxonomy') {
            if ($parts[1] === 'libraries') {
                return $this->resources->getTaxonomyLibraries();
            }

            if ($parts[1] === 'library' && isset($parts[2])) {
                return $this->resources->getTaxonomyLibraryByCode($parts[2]);
            }
        }

        if ($parts[0] === 'article' && isset($parts[1]) && $parts[2] === 'snapshot') {
            return $this->resources->getArticleSnapshot((int)$parts[1]);
        }

        if ($parts[0] === 'category' && isset($parts[1]) && $parts[2] === 'snapshot') {
            return $this->resources->getCategorySnapshot($parts[1]);
        }

        throw new RuntimeException("Unknown resource: $uri");
    }

    /**
     * Convert snake_case to camelCase
     */
    private function snakeToCamel(string $str): string
    {
        return lcfirst(str_replace('_', '', ucwords($str, '_')));
    }

    /**
     * Extract positional parameters from associative array
     */
    private function extractParams(array $params): array
    {
        return array_values($params);
    }

    /**
     * Create error response
     */
    private function errorResponse(string $message, ?int $id = null): array
    {
        $response = [
            'error' => [
                'code' => -32603,
                'message' => $message,
            ],
        ];

        if ($id) {
            $response['id'] = $id;
        }

        return $response;
    }
}
