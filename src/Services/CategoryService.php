<?php

namespace App\Services;

use PDO;
use RuntimeException;

class CategoryService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Get category snapshot including SEO data
     */
    public function getCategorySnapshotBySlug(string $slug): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT c.*, cs.* FROM categories c
                 LEFT JOIN category_seo cs ON c.id = cs.category_id
                 WHERE c.slug = ?'
            );
            $stmt->execute([$slug]);
            $result = $stmt->fetch();

            if (!$result) {
                throw new RuntimeException("Category slug '$slug' not found");
            }

            return [
                'ok' => true,
                'category' => $result,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to get category snapshot: ' . $e->getMessage());
        }
    }

    /**
     * Upsert category SEO data (create if not exists)
     */
    public function upsertCategorySeo(int $categoryId, array $seoData): array
    {
        try {
            // Check if SEO record exists
            $stmt = $this->pdo->prepare('SELECT id FROM category_seo WHERE category_id = ?');
            $stmt->execute([$categoryId]);
            $exists = $stmt->fetch();

            if ($exists) {
                // Update existing
                $updateFields = [];
                $params = [];
                foreach ($seoData as $field => $value) {
                    $updateFields[] = "$field = ?";
                    $params[] = $value;
                }
                $updateFields[] = 'updated_at = NOW()';
                $params[] = $categoryId;

                $stmt = $this->pdo->prepare(
                    'UPDATE category_seo SET ' . implode(', ', $updateFields) . ' WHERE category_id = ?'
                );
                $stmt->execute($params);
            } else {
                // Insert new
                $fields = array_keys($seoData);
                $fields[] = 'category_id';
                $placeholders = array_fill(0, count($fields), '?');

                $values = array_values($seoData);
                $values[] = $categoryId;

                $stmt = $this->pdo->prepare(
                    'INSERT INTO category_seo (' . implode(', ', $fields) . ')
                     VALUES (' . implode(', ', $placeholders) . ')'
                );
                $stmt->execute($values);
            }

            return [
                'ok' => true,
                'message' => 'Category SEO updated',
                'category_id' => $categoryId,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to upsert category SEO: ' . $e->getMessage());
        }
    }

    /**
     * Find categories missing SEO data
     */
    public function findCategoriesMissingSeo(): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT c.id, c.name, c.slug
                 FROM categories c
                 LEFT JOIN category_seo cs ON c.id = cs.category_id
                 WHERE cs.id IS NULL AND c.is_active = 1
                 ORDER BY c.name'
            );
            $stmt->execute();
            $categories = $stmt->fetchAll();

            return [
                'ok' => true,
                'count' => count($categories),
                'categories' => $categories,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to find categories missing SEO: ' . $e->getMessage());
        }
    }
}
