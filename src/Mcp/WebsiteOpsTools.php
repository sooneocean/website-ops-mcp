<?php

namespace App\Mcp;

use RuntimeException;

/**
 * MCP Tools for website operations
 * Each tool is a callable that takes input parameters and returns structured output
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

    /**
     * Tool: create_article_draft
     * Create a new article draft
     */
    public function createArticleDraft(string $title, string $slug, string $content, ?int $categoryId = null): array
    {
        try {
            return $this->articleService->createDraft($title, $slug, $content, $categoryId);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Tool: publish_article
     * Publish a draft article
     */
    public function publishArticle(int $articleId): array
    {
        try {
            return $this->articleService->publishArticle($articleId);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Tool: find_articles_missing_seo
     * Find published articles missing SEO metadata
     */
    public function findArticlesMissingSeo(): array
    {
        try {
            return $this->seoAuditService->findArticlesMissingSeo();
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Tool: find_categories_missing_seo
     * Find categories missing SEO metadata
     */
    public function findCategoriesMissingSeo(): array
    {
        try {
            return $this->categoryService->findCategoriesMissingSeo();
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Tool: upsert_category_seo
     * Update or create SEO metadata for a category
     */
    public function upsertCategorySeo(int $categoryId, array $seoData): array
    {
        try {
            return $this->categoryService->upsertCategorySeo($categoryId, $seoData);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Tool: search_master_tags
     * Search tag library including aliases
     */
    public function searchMasterTags(string $query): array
    {
        try {
            return $this->tagLibraryService->searchTags($query);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Tool: assign_article_tags
     * Assign tags to an article
     */
    public function assignArticleTags(int $articleId, array $tagIds): array
    {
        try {
            return $this->tagLibraryService->assignArticleTags($articleId, $tagIds);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Tool: rebuild_sitemap
     * Rebuild website sitemap
     */
    public function rebuildSitemap(): array
    {
        try {
            return $this->infraService->rebuildSitemap();
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Tool: purge_category_cache
     * Clear cache for category or all categories
     */
    public function purgeCategoryCache(?int $categoryId = null): array
    {
        try {
            return $this->infraService->purgeCategoryCache($categoryId);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Tool: purge_article_cache
     * Clear cache for article or all articles
     */
    public function purgeArticleCache(?int $articleId = null): array
    {
        try {
            return $this->infraService->purgeArticleCache($articleId);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Get all tool metadata for MCP discovery
     */
    public static function getToolDefinitions(): array
    {
        return [
            [
                'name' => 'create_article_draft',
                'description' => 'Create a new article draft with title, slug, and content',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'Article title'],
                        'slug' => ['type' => 'string', 'description' => 'URL-friendly slug'],
                        'content' => ['type' => 'string', 'description' => 'Article content (HTML or Markdown)'],
                        'category_id' => ['type' => 'integer', 'description' => 'Optional category ID'],
                    ],
                    'required' => ['title', 'slug', 'content'],
                ],
            ],
            [
                'name' => 'publish_article',
                'description' => 'Publish a draft article by ID',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'article_id' => ['type' => 'integer', 'description' => 'Article ID to publish'],
                    ],
                    'required' => ['article_id'],
                ],
            ],
            [
                'name' => 'find_articles_missing_seo',
                'description' => 'Find published articles missing SEO metadata',
                'inputSchema' => ['type' => 'object', 'properties' => []],
            ],
            [
                'name' => 'find_categories_missing_seo',
                'description' => 'Find categories missing SEO metadata',
                'inputSchema' => ['type' => 'object', 'properties' => []],
            ],
            [
                'name' => 'upsert_category_seo',
                'description' => 'Update or create SEO metadata for a category',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'category_id' => ['type' => 'integer'],
                        'seo_data' => ['type' => 'object', 'description' => 'SEO fields like meta_title, meta_description, og_title, og_description, og_image_url'],
                    ],
                    'required' => ['category_id', 'seo_data'],
                ],
            ],
            [
                'name' => 'search_master_tags',
                'description' => 'Search tag library including aliases',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Search keyword'],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'assign_article_tags',
                'description' => 'Assign tags to an article (replaces existing)',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'article_id' => ['type' => 'integer'],
                        'tag_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'List of tag IDs'],
                    ],
                    'required' => ['article_id', 'tag_ids'],
                ],
            ],
            [
                'name' => 'rebuild_sitemap',
                'description' => 'Rebuild website sitemap',
                'inputSchema' => ['type' => 'object', 'properties' => []],
            ],
            [
                'name' => 'purge_category_cache',
                'description' => 'Clear cache for category or all categories',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'category_id' => ['type' => 'integer', 'description' => 'Optional category ID, omit to purge all'],
                    ],
                ],
            ],
            [
                'name' => 'purge_article_cache',
                'description' => 'Clear cache for article or all articles',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'article_id' => ['type' => 'integer', 'description' => 'Optional article ID, omit to purge all'],
                    ],
                ],
            ],
        ];
    }
}
