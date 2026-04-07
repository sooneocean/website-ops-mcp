<?php

namespace App\Services;

use PDO;
use RuntimeException;

class TagLibraryService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * List all active tag libraries
     */
    public function listLibraries(): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, code, name, description
                 FROM tag_libraries
                 WHERE is_active = 1
                 ORDER BY name'
            );
            $stmt->execute();
            $libraries = $stmt->fetchAll();

            return [
                'ok' => true,
                'count' => count($libraries),
                'libraries' => $libraries,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to list tag libraries: ' . $e->getMessage());
        }
    }

    /**
     * List all tags in a library by code
     */
    public function listTagsByLibraryCode(string $libraryCode): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT t.id, t.name, t.slug, t.tag_type, t.description, t.parent_id
                 FROM tags t
                 JOIN tag_libraries tl ON t.library_id = tl.id
                 WHERE tl.code = ? AND t.is_active = 1
                 ORDER BY t.name'
            );
            $stmt->execute([$libraryCode]);
            $tags = $stmt->fetchAll();

            if (empty($tags)) {
                throw new RuntimeException("Library code '$libraryCode' not found or has no tags");
            }

            return [
                'ok' => true,
                'count' => count($tags),
                'library_code' => $libraryCode,
                'tags' => $tags,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to list tags: ' . $e->getMessage());
        }
    }

    /**
     * Search tags and aliases by keyword
     */
    public function searchTags(string $query): array
    {
        try {
            $searchTerm = "%$query%";

            $stmt = $this->pdo->prepare(
                'SELECT t.id, t.name, t.slug, t.tag_type, tl.code as library_code, NULL as alias_name, "tag" as match_type
                 FROM tags t
                 JOIN tag_libraries tl ON t.library_id = tl.id
                 WHERE (t.name LIKE ? OR t.slug LIKE ?) AND t.is_active = 1
                 UNION
                 SELECT ta.tag_id as id, t.name, t.slug, t.tag_type, tl.code as library_code, ta.alias_name, "alias" as match_type
                 FROM tag_aliases ta
                 JOIN tags t ON ta.tag_id = t.id
                 JOIN tag_libraries tl ON t.library_id = tl.id
                 WHERE (ta.alias_name LIKE ? OR ta.alias_slug LIKE ?) AND t.is_active = 1
                 ORDER BY match_type DESC, name'
            );
            $stmt->execute([$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
            $results = $stmt->fetchAll();

            return [
                'ok' => true,
                'query' => $query,
                'count' => count($results),
                'results' => $results,
            ];
        } catch (\Exception $e) {
            throw new RuntimeException('Failed to search tags: ' . $e->getMessage());
        }
    }

    /**
     * Assign tags to an article (replace existing)
     */
    public function assignArticleTags(int $articleId, array $tagIds): array
    {
        try {
            $this->pdo->beginTransaction();

            // Delete existing tags for this article
            $stmt = $this->pdo->prepare('DELETE FROM article_tags WHERE article_id = ?');
            $stmt->execute([$articleId]);

            // Insert new tags
            if (!empty($tagIds)) {
                $stmt = $this->pdo->prepare(
                    'INSERT INTO article_tags (article_id, tag_id) VALUES (?, ?)'
                );
                foreach ($tagIds as $tagId) {
                    $stmt->execute([$articleId, $tagId]);
                }
            }

            $this->pdo->commit();

            return [
                'ok' => true,
                'message' => 'Article tags assigned',
                'article_id' => $articleId,
                'tag_count' => count($tagIds),
            ];
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw new RuntimeException('Failed to assign tags: ' . $e->getMessage());
        }
    }
}
