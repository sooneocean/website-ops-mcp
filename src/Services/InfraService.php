<?php

namespace App\Services;

use PDO;
use RuntimeException;

class InfraService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Rebuild sitemap (stub for now, can integrate with real sitemap generator)
     */
    public function rebuildSitemap(): array
    {
        try {
            // Get all published articles
            $stmt = $this->pdo->prepare(
                'SELECT id, slug, updated_at FROM articles WHERE status = "published" ORDER BY updated_at DESC'
            );
            $stmt->execute();
            $articles = $stmt->fetchAll();

            // Get all active categories
            $stmt = $this->pdo->prepare(
                'SELECT id, slug, updated_at FROM categories WHERE is_active = 1 ORDER BY updated_at DESC'
            );
            $stmt->execute();
            $categories = $stmt->fetchAll();

            // In a real implementation, this would:
            // 1. Generate XML sitemap
            // 2. Write to file
            // 3. Submit to search engines
            // For now, just return counts

            return [
                'ok' => true,
                'message' => 'Sitemap rebuild triggered',
                'articles_included' => count($articles),
                'categories_included' => count($categories),
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to rebuild sitemap: ' . $e->getMessage());
        }
    }

    /**
     * Purge category cache (stub for now, can integrate with real cache system)
     */
    public function purgeCategoryCache(?int $categoryId = null): array
    {
        try {
            // In a real implementation, this would:
            // 1. Clear Redis/Memcached entries
            // 2. Clear CDN cache
            // 3. Log the purge event
            // For now, just return success

            $message = $categoryId
                ? "Cache purged for category ID $categoryId"
                : "All category caches purged";

            return [
                'ok' => true,
                'message' => $message,
                'category_id' => $categoryId,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to purge category cache: ' . $e->getMessage());
        }
    }

    /**
     * Purge article cache (stub for now, can integrate with real cache system)
     */
    public function purgeArticleCache(?int $articleId = null): array
    {
        try {
            // In a real implementation, this would:
            // 1. Clear Redis/Memcached entries
            // 2. Clear CDN cache
            // 3. Log the purge event
            // For now, just return success

            $message = $articleId
                ? "Cache purged for article ID $articleId"
                : "All article caches purged";

            return [
                'ok' => true,
                'message' => $message,
                'article_id' => $articleId,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to purge article cache: ' . $e->getMessage());
        }
    }
}
