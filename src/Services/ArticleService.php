<?php

namespace App\Services;

use PDO;
use RuntimeException;

class ArticleService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Create a new article draft
     */
    public function createDraft(string $title, string $slug, string $content, ?int $categoryId = null): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO articles (title, slug, content, status, category_id)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$title, $slug, $content, 'draft', $categoryId]);

            $articleId = (int)$this->pdo->lastInsertId();

            return [
                'ok' => true,
                'message' => 'Article draft created',
                'article_id' => $articleId,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to create article draft: ' . $e->getMessage());
        }
    }

    /**
     * Publish an article by ID
     */
    public function publishArticle(int $articleId): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE articles SET status = ?, published_at = NOW()
                 WHERE id = ?'
            );
            $stmt->execute(['published', $articleId]);

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException("Article ID $articleId not found");
            }

            return [
                'ok' => true,
                'message' => 'Article published',
                'article_id' => $articleId,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to publish article: ' . $e->getMessage());
        }
    }

    /**
     * Get article snapshot with category and tags
     */
    public function getArticleSnapshot(int $articleId): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT a.*, c.name as category_name, c.slug as category_slug
                 FROM articles a
                 LEFT JOIN categories c ON a.category_id = c.id
                 WHERE a.id = ?'
            );
            $stmt->execute([$articleId]);
            $article = $stmt->fetch();

            if (!$article) {
                throw new RuntimeException("Article ID $articleId not found");
            }

            // Get tags
            $stmt = $this->pdo->prepare(
                'SELECT t.id, t.name, t.slug, t.tag_type, tl.code as library_code
                 FROM tags t
                 JOIN tag_libraries tl ON t.library_id = tl.id
                 WHERE t.id IN (SELECT tag_id FROM article_tags WHERE article_id = ?)'
            );
            $stmt->execute([$articleId]);
            $tags = $stmt->fetchAll();

            $article['tags'] = $tags ?: [];

            return [
                'ok' => true,
                'article' => $article,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to get article snapshot: ' . $e->getMessage());
        }
    }

    /**
     * List recent articles with optional limit
     */
    public function listRecentArticles(int $limit = 20): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT a.*, c.name as category_name
                 FROM articles a
                 LEFT JOIN categories c ON a.category_id = c.id
                 ORDER BY a.created_at DESC
                 LIMIT ?'
            );
            $stmt->execute([$limit]);
            $articles = $stmt->fetchAll();

            return [
                'ok' => true,
                'count' => count($articles),
                'articles' => $articles,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to list articles: ' . $e->getMessage());
        }
    }
}
