<?php

namespace App\Services;

use PDO;
use RuntimeException;

class SeoAuditService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Find articles missing SEO metadata
     */
    public function findArticlesMissingSeo(): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT a.id, a.title, a.slug, a.status,
                        IF(a.meta_title IS NULL OR a.meta_title = "", 1, 0) as missing_meta_title,
                        IF(a.meta_description IS NULL OR a.meta_description = "", 1, 0) as missing_meta_description,
                        IF(a.og_title IS NULL OR a.og_title = "", 1, 0) as missing_og_title,
                        IF(a.og_description IS NULL OR a.og_description = "", 1, 0) as missing_og_description,
                        IF(a.og_image_url IS NULL OR a.og_image_url = "", 1, 0) as missing_og_image
                 FROM articles a
                 WHERE a.status = "published"
                 AND (a.meta_title IS NULL OR a.meta_title = ""
                      OR a.meta_description IS NULL OR a.meta_description = ""
                      OR a.og_title IS NULL OR a.og_title = ""
                      OR a.og_description IS NULL OR a.og_description = "")
                 ORDER BY a.published_at DESC'
            );
            $stmt->execute();
            $articles = $stmt->fetchAll();

            return [
                'ok' => true,
                'count' => count($articles),
                'articles' => $articles,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to find articles missing SEO: ' . $e->getMessage());
        }
    }

    /**
     * Generate content health summary
     */
    public function contentHealthSummary(): array
    {
        try {
            // Count articles missing SEO
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*) as count FROM articles a
                 WHERE a.status = "published"
                 AND (a.meta_title IS NULL OR a.meta_title = ""
                      OR a.meta_description IS NULL OR a.meta_description = "")'
            );
            $stmt->execute();
            $articlesWithoutSeo = (int)$stmt->fetch()['count'];

            // Count categories missing SEO
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*) as count FROM categories c
                 LEFT JOIN category_seo cs ON c.id = cs.category_id
                 WHERE c.is_active = 1 AND cs.id IS NULL'
            );
            $stmt->execute();
            $categoriesWithoutSeo = (int)$stmt->fetch()['count'];

            // Count draft articles
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*) as count FROM articles WHERE status = "draft"'
            );
            $stmt->execute();
            $draftArticles = (int)$stmt->fetch()['count'];

            // Total published articles
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*) as count FROM articles WHERE status = "published"'
            );
            $stmt->execute();
            $publishedArticles = (int)$stmt->fetch()['count'];

            // Total categories
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*) as count FROM categories WHERE is_active = 1'
            );
            $stmt->execute();
            $totalCategories = (int)$stmt->fetch()['count'];

            return [
                'ok' => true,
                'summary' => [
                    'articles_missing_seo' => $articlesWithoutSeo,
                    'categories_missing_seo' => $categoriesWithoutSeo,
                    'draft_articles' => $draftArticles,
                    'published_articles' => $publishedArticles,
                    'total_categories' => $totalCategories,
                    'health_score' => $this->calculateHealthScore(
                        $articlesWithoutSeo,
                        $categoriesWithoutSeo,
                        $publishedArticles,
                        $totalCategories
                    ),
                ],
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to generate content health summary: ' . $e->getMessage());
        }
    }

    /**
     * Calculate health score (0-100)
     */
    private function calculateHealthScore(int $articlesWithoutSeo, int $categoriesWithoutSeo, int $publishedArticles, int $totalCategories): int
    {
        if ($publishedArticles === 0 && $totalCategories === 0) {
            return 100; // No content yet
        }

        $articleScore = $publishedArticles > 0
            ? (($publishedArticles - $articlesWithoutSeo) / $publishedArticles) * 100
            : 100;

        $categoryScore = $totalCategories > 0
            ? (($totalCategories - $categoriesWithoutSeo) / $totalCategories) * 100
            : 100;

        return (int)(($articleScore + $categoryScore) / 2);
    }
}
