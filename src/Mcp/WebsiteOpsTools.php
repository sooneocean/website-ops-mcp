<?php

namespace App\Mcp;

/**
 * MCP Tools for website operations
 */
class WebsiteOpsTools
{
    public function __construct(
        private \App\Services\ArticleService $articleService,
        private \App\Services\CategoryService $categoryService,
        private \App\Services\TagLibraryService $tagLibraryService,
        private \App\Services\SeoAuditService $seoAuditService,
        private \App\Services\InfraService $infraService,
    ) {
    }

    // Tools will be implemented in Phase D
    // Placeholder methods for now
}
