<?php

namespace App\Mcp;

use RuntimeException;

/**
 * MCP Resources for website operations
 * Resources provide read-only data for AI decision-making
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

    /**
     * Resource: ops://dashboard/content-health
     * Content health summary
     */
    public function getDashboardContentHealth(): array
    {
        try {
            return $this->seoAuditService->contentHealthSummary();
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Resource: ops://taxonomy/libraries
     * List all tag libraries
     */
    public function getTaxonomyLibraries(): array
    {
        try {
            return $this->tagLibraryService->listLibraries();
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Resource: ops://taxonomy/library/{libraryCode}
     * List tags in a specific library
     */
    public function getTaxonomyLibraryByCode(string $libraryCode): array
    {
        try {
            return $this->tagLibraryService->listTagsByLibraryCode($libraryCode);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Resource: ops://article/{articleId}/snapshot
     * Get article snapshot with relations
     */
    public function getArticleSnapshot(int $articleId): array
    {
        try {
            return $this->articleService->getArticleSnapshot($articleId);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Resource: ops://category/{slug}/snapshot
     * Get category snapshot with SEO data
     */
    public function getCategorySnapshot(string $slug): array
    {
        try {
            return $this->categoryService->getCategorySnapshotBySlug($slug);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Get all resource metadata for MCP discovery
     */
    public static function getResourceDefinitions(): array
    {
        return [
            [
                'uri' => 'ops://dashboard/content-health',
                'name' => 'content-health',
                'description' => 'Content health summary including SEO audit counts',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'ops://taxonomy/libraries',
                'name' => 'taxonomy-libraries',
                'description' => 'List of all available tag libraries',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'ops://taxonomy/library/{libraryCode}',
                'name' => 'taxonomy-library-by-code',
                'description' => 'Tags in a specific library identified by code',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'ops://article/{articleId}/snapshot',
                'name' => 'article-snapshot',
                'description' => 'Article snapshot with category and tags',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'ops://category/{slug}/snapshot',
                'name' => 'category-snapshot',
                'description' => 'Category snapshot with SEO metadata',
                'mimeType' => 'application/json',
            ],
        ];
    }
}
