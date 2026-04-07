<?php

namespace App\Mcp;

/**
 * MCP Resources for website operations
 */
class WebsiteOpsResources
{
    public function __construct(
        private \App\Services\ArticleService $articleService,
        private \App\Services\CategoryService $categoryService,
        private \App\Services\TagLibraryService $tagLibraryService,
        private \App\Services\SeoAuditService $seoAuditService,
    ) {
    }

    // Resources will be implemented in Phase D
    // Placeholder methods for now
}
