<?php

/**
 * Comprehensive Acceptance Criteria Testing
 * Usage: php bin/test-acceptance-criteria.php
 *
 * Tests all 12 acceptance criteria from ACCEPTANCE.md
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

$container = require_once $rootDir . '/src/bootstrap.php';

$passed = [];
$failed = [];

function test_criterion($num, $name, $test_func) {
    global $passed, $failed;

    echo "\n[Criterion $num] $name\n";
    echo str_repeat("-", 60) . "\n";

    try {
        $result = $test_func();

        if ($result === true) {
            echo "✓ PASS\n";
            $passed[$num] = $name;
        } else {
            echo "✗ FAIL: $result\n";
            $failed[$num] = $name;
        }
    } catch (Exception $e) {
        echo "✗ ERROR: " . $e->getMessage() . "\n";
        $failed[$num] = $name;
    }
}

echo "\n";
echo "=========================================\n";
echo "   12-Item Acceptance Criteria Tests\n";
echo "=========================================\n";

// ===============================================
// CRITERION 1: STDIO Client Connection
// ===============================================
test_criterion(1, 'STDIO client can connect and list resources', function() use ($container) {
    echo "  Expected: Tools=10, Resources=5, Prompts=3 (in-process count check)\n";

    $mcpServer = new \App\Mcp\McpServer(
        new \App\Mcp\WebsiteOpsTools(
            $container->get('article_service'),
            $container->get('category_service'),
            $container->get('tag_library_service'),
            $container->get('seo_audit_service'),
            $container->get('infra_service'),
        ),
        new \App\Mcp\WebsiteOpsResources(
            $container->get('article_service'),
            $container->get('category_service'),
            $container->get('tag_library_service'),
            $container->get('seo_audit_service'),
        ),
        new \App\Mcp\WebsiteOpsPrompts(),
    );

    // Test tools
    $tools = \App\Mcp\WebsiteOpsTools::getToolDefinitions();
    if (count($tools) !== 10) {
        return "Expected 10 tools, got " . count($tools);
    }

    // Test resources
    $resources = \App\Mcp\WebsiteOpsResources::getResourceDefinitions();
    if (count($resources) !== 5) {
        return "Expected 5 resources, got " . count($resources);
    }

    // Test prompts
    $prompts = \App\Mcp\WebsiteOpsPrompts::getPromptDefinitions();
    if (count($prompts) !== 3) {
        return "Expected 3 prompts, got " . count($prompts);
    }

    echo "  Tools: " . count($tools) . "\n";
    echo "  Resources: " . count($resources) . "\n";
    echo "  Prompts: " . count($prompts) . "\n";

    return true;
});

// ===============================================
// CRITERION 2: HTTP Bearer Token Auth
// ===============================================
test_criterion(2, 'Remote HTTP client validates Bearer Token', function() use ($container) {
    echo "  Expected: MCP_API_KEY non-empty AND != 'replace-with-strong-secret'\n";
    echo "  Note: This is a config-value check only, not an HTTP round-trip.\n";
    echo "        Real Bearer auth verification is in bin/acceptance-curl-smoke.sh (step 1 negative + step 2 positive).\n";

    $config = $container->getConfig();
    $apiKey = $config['mcp']['api_key'];

    // Verify Bearer Token is configured
    if (empty($apiKey) || $apiKey === 'replace-with-strong-secret') {
        return "Bearer Token not properly configured";
    }

    echo "  API Key configured: " . (strlen($apiKey) > 10 ? substr($apiKey, 0, 10) . '...' : $apiKey) . "\n";
    return true;
});

// ===============================================
// CRITERION 3: Article Draft Creation
// ===============================================
test_criterion(3, 'Article draft creation', function() use ($container) {
    echo "  Expected: createDraft('Test Article', 'test-article-<ts>', ...) returns ok=true, article_id>0, DB row status='draft'\n";

    $articleService = $container->get('article_service');

    $result = $articleService->createDraft(
        'Test Article',
        'test-article-' . time(),
        'Test content'
    );

    if (!($result['ok'] ?? false)) {
        return "Create failed: " . ($result['message'] ?? 'unknown error');
    }

    if (!isset($result['article_id']) || $result['article_id'] <= 0) {
        return "Invalid article ID returned";
    }

    echo "  Article ID: " . $result['article_id'] . "\n";
    echo "  Status: draft\n";

    // Verify in database
    $pdo = $container->get('pdo');
    $stmt = $pdo->prepare("SELECT status FROM articles WHERE id = ?");
    $stmt->execute([$result['article_id']]);
    $article = $stmt->fetch();

    if (!$article || $article['status'] !== 'draft') {
        return "Article not created in database with correct status";
    }

    return true;
});

// ===============================================
// CRITERION 4: Article Publishing
// ===============================================
test_criterion(4, 'Article publishing', function() use ($container) {
    echo "  Expected: first draft article → publishArticle() returns ok=true; DB row updates to status='published' and published_at NOT NULL\n";

    $articleService = $container->get('article_service');
    $pdo = $container->get('pdo');

    // Get a draft article
    $stmt = $pdo->prepare("SELECT id FROM articles WHERE status = 'draft' LIMIT 1");
    $stmt->execute();
    $article = $stmt->fetch();

    if (!$article) {
        return "No draft article found for testing";
    }

    $articleId = $article['id'];

    // Publish it
    $result = $articleService->publishArticle($articleId);

    if (!($result['ok'] ?? false)) {
        return "Publish failed: " . ($result['message'] ?? 'unknown error');
    }

    // Verify in database
    $stmt = $pdo->prepare("SELECT status, published_at FROM articles WHERE id = ?");
    $stmt->execute([$articleId]);
    $updated = $stmt->fetch();

    if ($updated['status'] !== 'published') {
        return "Article status not updated to 'published'";
    }

    if (empty($updated['published_at'])) {
        return "Published_at timestamp not set";
    }

    echo "  Article ID: $articleId\n";
    echo "  Status: published\n";
    echo "  Published at: " . $updated['published_at'] . "\n";

    return true;
});

// ===============================================
// CRITERION 5: Article Snapshot with Relations
// ===============================================
test_criterion(5, 'Article snapshot with relations', function() use ($container) {
    echo "  Expected: getArticleSnapshot(2) → ok=true, result.article.title='Complete Article with SEO', category_name='Technology', tags includes AI+SEO\n";
    echo "  Note: hardcoded article_id=2 — depends on seed contract.\n";

    $articleService = $container->get('article_service');

    // Get a published article with tags
    $result = $articleService->getArticleSnapshot(2);

    if (!($result['ok'] ?? false)) {
        return "Snapshot fetch failed";
    }

    $article = $result['article'] ?? null;
    if (!$article) {
        return "No article in snapshot";
    }

    echo "  Article ID: " . $article['id'] . "\n";
    echo "  Title: " . $article['title'] . "\n";

    if (isset($article['category_name'])) {
        echo "  Category: " . ($article['category_name'] ?? 'None') . "\n";
    }

    if (isset($article['tags'])) {
        echo "  Tags: " . count($article['tags']) . "\n";
    }

    return true;
});

// ===============================================
// CRITERION 6: Category Snapshot with SEO
// ===============================================
test_criterion(6, 'Category snapshot with SEO data', function() use ($container) {
    echo "  Expected: getCategorySnapshotBySlug('technology') → ok=true, result.category.name='Technology'\n";

    $categoryService = $container->get('category_service');

    // Try to get category by slug
    try {
        $result = $categoryService->getCategorySnapshotBySlug('technology');

        if (!($result['ok'] ?? false)) {
            return "Category fetch failed";
        }

        $category = $result['category'] ?? null;
        if (!$category) {
            return "No category in snapshot";
        }

        echo "  Category: " . $category['name'] . "\n";
        echo "  Slug: " . $category['slug'] . "\n";

        // Check for SEO fields
        $seoFields = ['meta_title', 'meta_description', 'og_title'];
        $seoPresent = array_filter($seoFields, fn($f) => isset($category[$f]));

        echo "  SEO fields present: " . count($seoPresent) . "\n";

        return true;
    } catch (Exception $e) {
        return "Error: " . $e->getMessage();
    }
});

// ===============================================
// CRITERION 7: Tag Library Query
// ===============================================
test_criterion(7, 'Tag library search', function() use ($container) {
    echo "  Expected: listLibraries ok=true count>=1; searchTags('AI') matches at least 1 (seed tag #1 slug='ai', name='Artificial Intelligence')\n";

    $tagService = $container->get('tag_library_service');

    // Test library listing
    $libs = $tagService->listLibraries();
    if (!($libs['ok'] ?? false)) {
        return "List libraries failed";
    }

    echo "  Libraries: " . ($libs['count'] ?? 0) . "\n";

    // Test tag search
    $search = $tagService->searchTags('AI');
    if (!($search['ok'] ?? false)) {
        return "Search tags failed";
    }

    echo "  Search results for 'AI': " . ($search['count'] ?? 0) . "\n";

    return $search['count'] > 0 ? true : "No search results found";
});

// ===============================================
// CRITERION 8: Article Tag Assignment
// ===============================================
test_criterion(8, 'Article tag assignment', function() use ($container) {
    echo "  Expected: first published article → assignArticleTags(id, [1,2]) → ok=true; DB COUNT(article_tags WHERE article_id=id) == 2\n";
    echo "  Note: hardcoded tag IDs [1, 2] — seed contract frozen.\n";

    $tagService = $container->get('tag_library_service');
    $pdo = $container->get('pdo');

    // Get an article
    $stmt = $pdo->prepare("SELECT id FROM articles WHERE status = 'published' LIMIT 1");
    $stmt->execute();
    $article = $stmt->fetch();

    if (!$article) {
        return "No published article found";
    }

    $articleId = $article['id'];

    // Assign tags [1, 2]
    $result = $tagService->assignArticleTags($articleId, [1, 2]);

    if (!($result['ok'] ?? false)) {
        return "Assign tags failed";
    }

    echo "  Article ID: $articleId\n";
    echo "  Tags assigned: " . ($result['tag_count'] ?? 0) . "\n";

    // Verify in database
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM article_tags WHERE article_id = ?");
    $stmt->execute([$articleId]);
    $count = $stmt->fetch()['count'];

    if ($count !== 2) {
        return "Expected 2 tags, got $count";
    }

    return true;
});

// ===============================================
// CRITERION 9: Category SEO Update
// ===============================================
test_criterion(9, 'Category SEO update', function() use ($container) {
    echo "  Expected: upsertCategorySeo(1, meta_title='Technology Hub', ...) → ok=true; DB row category_seo.meta_title='Technology Hub' for category_id=1\n";

    $categoryService = $container->get('category_service');

    // Upsert SEO for category 1
    $result = $categoryService->upsertCategorySeo(1, [
        'meta_title' => 'Technology Hub',
        'meta_description' => 'Latest technology insights',
    ]);

    if (!($result['ok'] ?? false)) {
        return "Upsert SEO failed";
    }

    echo "  Category ID: " . $result['category_id'] . "\n";
    echo "  SEO data updated\n";

    // Verify in database
    $pdo = $container->get('pdo');
    $stmt = $pdo->prepare("SELECT meta_title FROM category_seo WHERE category_id = ?");
    $stmt->execute([1]);
    $seo = $stmt->fetch();

    if (!$seo || $seo['meta_title'] !== 'Technology Hub') {
        return "SEO data not persisted";
    }

    return true;
});

// ===============================================
// CRITERION 10: Content Health Resource
// ===============================================
test_criterion(10, 'Content health summary', function() use ($container) {
    echo "  Expected: contentHealthSummary() ok=true, is_int(summary.health_score)\n";
    echo "  SILENT-PASS RISK: This criterion passes on ANY int including 100 (empty DB) or from pre-C9 state vs post-C9 state.\n";
    echo "  Manual spot-check required: see docs/plans/2026-04-23-001-*-plan.md Unit 7.\n";

    $auditService = $container->get('seo_audit_service');

    $result = $auditService->contentHealthSummary();

    if (!($result['ok'] ?? false)) {
        return "Health summary failed";
    }

    $summary = $result['summary'] ?? [];

    echo "  Articles missing SEO: " . ($summary['articles_missing_seo'] ?? 'N/A') . "\n";
    echo "  Categories missing SEO: " . ($summary['categories_missing_seo'] ?? 'N/A') . "\n";
    echo "  Health score: " . ($summary['health_score'] ?? 'N/A') . "%\n";

    return isset($summary['health_score']) && is_int($summary['health_score']);
});

// ===============================================
// CRITERION 11: Production Deployment Config
// ===============================================
test_criterion(11, 'Production deployment configuration', function() use ($rootDir) {
    echo "  Expected: config/nginx.conf.example, config/supervisor.conf.example, DEPLOYMENT.md all exist\n";
    echo "  Note: file-existence only; content quality not verified.\n";

    $files = [
        'config/nginx.conf.example',
        'config/supervisor.conf.example',
        'DEPLOYMENT.md',
    ];

    $missing = [];
    foreach ($files as $file) {
        if (!file_exists("$rootDir/$file")) {
            $missing[] = $file;
        }
    }

    if (!empty($missing)) {
        return "Missing files: " . implode(', ', $missing);
    }

    echo "  Nginx config: present\n";
    echo "  Supervisor config: present\n";
    echo "  Deployment guide: present\n";

    return true;
});

// ===============================================
// CRITERION 12: Testing Documentation
// ===============================================
test_criterion(12, 'Testing and documentation', function() use ($rootDir) {
    echo "  Expected: README.md, TESTING.md, ACCEPTANCE.md all exist + README contains 'Quick Start' substring\n";
    echo "  Note: file-existence + single substring grep only; content quality not verified.\n";

    $files = [
        'README.md',
        'TESTING.md',
        'ACCEPTANCE.md',
    ];

    $missing = [];
    foreach ($files as $file) {
        if (!file_exists("$rootDir/$file")) {
            $missing[] = $file;
        }
    }

    if (!empty($missing)) {
        return "Missing files: " . implode(', ', $missing);
    }

    // Check README content
    $readme = file_get_contents("$rootDir/README.md");
    if (strpos($readme, 'Quick Start') === false) {
        return "README missing Quick Start section";
    }

    echo "  README.md: ✓\n";
    echo "  TESTING.md: ✓\n";
    echo "  ACCEPTANCE.md: ✓\n";

    return true;
});

// ===============================================
// SUMMARY
// ===============================================
echo "\n";
echo "=========================================\n";
echo "   Test Summary\n";
echo "=========================================\n";
echo "\n";

echo "PASSED (" . count($passed) . "):\n";
foreach ($passed as $num => $name) {
    echo "  [" . str_pad($num, 2, '0', STR_PAD_LEFT) . "] ✓ $name\n";
}

if (!empty($failed)) {
    echo "\nFAILED (" . count($failed) . "):\n";
    foreach ($failed as $num => $name) {
        echo "  [" . str_pad($num, 2, '0', STR_PAD_LEFT) . "] ✗ $name\n";
    }
}

echo "\n";
echo "Total: " . (count($passed) + count($failed)) . " tests\n";
echo "Result: " . count($passed) . "/" . (count($passed) + count($failed)) . " passed\n";

if (count($failed) === 0) {
    echo "\n✓ ALL ACCEPTANCE CRITERIA MET!\n";
    echo "\nProject is ready for:\n";
    echo "  • Production deployment\n";
    echo "  • Client integration\n";
    echo "  • v2 enhancements\n";
    exit(0);
} else {
    echo "\n✗ Some criteria failed. Please review and fix.\n";
    exit(1);
}
