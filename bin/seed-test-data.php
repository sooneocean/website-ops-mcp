<?php

/**
 * Seed Test Data for Acceptance Testing
 * Usage: php bin/seed-test-data.php
 *
 * Populates database with sample data for 12-item acceptance testing.
 *
 * SEED CONTRACT (frozen 2026-04-23):
 *   tag_libraries : 1 row   (id=1, code='general')
 *   tags          : 3 rows  (id=1 AI, id=2 SEO, id=3 Marketing; all library_id=1)
 *   categories    : 1 row   (id=1, slug='technology')
 *   category_seo  : 0 rows  (populated by acceptance criterion 9)
 *   articles      : 3 rows  (id=1 draft, id=2 published w/ SEO, id=3 published no SEO)
 *   article_tags  : 2 rows  (article 2 ↔ tags 1 & 2)
 *
 * This contract is LOAD-BEARING for bin/test-acceptance-criteria.php:
 *   - criterion 5 reads article_id=2
 *   - criterion 8 assigns tag IDs [1, 2]
 *   - criterion 9 upserts category_id=1
 *   - criterion 7 searches 'AI' (matches tag #1 via slug/name)
 *
 * Changing row counts / IDs here REQUIRES updating the criteria harness
 * in lockstep. See docs/plans/2026-04-23-001-feat-acceptance-validation-pipeline-plan.md
 * Unit 3 ("Seed Contract 凍結") for rationale.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

$container = require_once $rootDir . '/src/bootstrap.php';

try {
    $pdo = $container->get('pdo');

    echo "\n========================================\n";
    echo "   Test Data Seeding\n";
    echo "========================================\n\n";

    // 1. Create tag library
    echo "[1/5] Creating tag library...\n";
    $pdo->exec("TRUNCATE TABLE tag_libraries");
    $stmt = $pdo->prepare("INSERT INTO tag_libraries (code, name) VALUES (?, ?)");
    $stmt->execute(['general', 'General Tags']);
    echo "      ✓ Tag library created\n";

    // 2. Create tags
    echo "[2/5] Creating sample tags...\n";
    $pdo->exec("TRUNCATE TABLE tags");
    $stmt = $pdo->prepare(
        "INSERT INTO tags (library_id, name, slug, tag_type) VALUES (?, ?, ?, ?)"
    );
    $tags = [
        [1, 'Artificial Intelligence', 'ai', 'topic'],
        [1, 'Search Engine Optimization', 'seo', 'topic'],
        [1, 'Marketing', 'marketing', 'topic'],
    ];
    foreach ($tags as $tag) {
        $stmt->execute($tag);
    }
    echo "      ✓ 3 sample tags created\n";

    // 3. Create category
    echo "[3/5] Creating sample category...\n";
    $pdo->exec("TRUNCATE TABLE categories");
    $pdo->exec("TRUNCATE TABLE category_seo");
    $stmt = $pdo->prepare("INSERT INTO categories (name, slug) VALUES (?, ?)");
    $stmt->execute(['Technology', 'technology']);
    echo "      ✓ Category created\n";

    // 4. Create articles
    echo "[4/5] Creating sample articles...\n";
    $pdo->exec("TRUNCATE TABLE articles");
    $pdo->exec("TRUNCATE TABLE article_tags");

    $stmt = $pdo->prepare(
        "INSERT INTO articles (title, slug, content, status, category_id, meta_title, meta_description)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    // Draft article (without SEO)
    $stmt->execute([
        'Draft Article About AI',
        'draft-ai-article',
        'This is a draft article about artificial intelligence.',
        'draft',
        1,
        null,
        null,
    ]);

    // Published article (with SEO)
    $stmt->execute([
        'Complete Article with SEO',
        'complete-article-seo',
        'This article has complete SEO metadata.',
        'published',
        1,
        'Complete Article - AI & SEO Guide',
        'Learn how to optimize your AI content for search engines.',
    ]);

    // Published article (without SEO)
    $stmt->execute([
        'Published but No SEO',
        'published-no-seo',
        'This published article is missing SEO metadata.',
        'published',
        1,
        null,
        null,
    ]);

    echo "      ✓ 3 sample articles created\n";

    // 5. Assign tags to article
    echo "[5/5] Assigning tags to article...\n";
    $stmt = $pdo->prepare("INSERT INTO article_tags (article_id, tag_id) VALUES (?, ?)");
    $stmt->execute([2, 1]); // Article 2, Tag 1 (AI)
    $stmt->execute([2, 2]); // Article 2, Tag 2 (SEO)
    echo "      ✓ Tags assigned\n";

    echo "\n========================================\n";
    echo "   ✓ Test Data Seeded Successfully\n";
    echo "========================================\n";
    echo "\nTest data summary:\n";
    echo "  • Tag libraries: 1\n";
    echo "  • Tags: 3\n";
    echo "  • Categories: 1\n";
    echo "  • Articles: 3 (1 draft, 2 published)\n";
    echo "  • Article tags: 2\n";
    echo "\nReady for acceptance testing!\n\n";

} catch (Exception $e) {
    echo "\n✗ Error: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
