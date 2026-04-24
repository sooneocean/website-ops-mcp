# Acceptance Criteria & Verification

This document outlines the 12 acceptance criteria that must be verified before the Website Operations MCP Server is considered complete.

## Overview

The project is complete when all 12 criteria below are satisfied. Each criterion includes verification steps and expected outcomes.

---

## Criterion 1: STDIO Client Can Connect and List Resources

**Requirement:** Local STDIO MCP client can connect and list all Tools, Resources, and Prompts.

**Verification Steps:**

```bash
# Start STDIO server
php mcp/stdio-server.php

# In another terminal, test with MCP client or direct PHP test
php -r "
require 'vendor/autoload.php';

// STDIO server should list:
// - 10 Tools (create_article_draft, publish_article, etc.)
// - 5 Resources (ops://dashboard/content-health, etc.)
// - 3 Prompts (generate_article_meta, etc.)

echo 'Tools defined: ' . count(\App\Mcp\WebsiteOpsTools::getToolDefinitions()) . PHP_EOL;
echo 'Resources defined: ' . count(\App\Mcp\WebsiteOpsResources::getResourceDefinitions()) . PHP_EOL;
echo 'Prompts defined: ' . count(\App\Mcp\WebsiteOpsPrompts::getPromptDefinitions()) . PHP_EOL;
"
```

**Expected Output:**
```
Tools defined: 10
Resources defined: 5
Prompts defined: 3
```

**Status:** ✓ / ✗

---

## Criterion 2: Remote HTTP Client Can Connect via Bearer Token

**Requirement:** Remote HTTP client can authenticate using Bearer Token and access the MCP server.

**Verification Steps:**

```bash
# Start HTTP server
php mcp/http-server.php

# Get Bearer token
TOKEN=$(grep MCP_API_KEY .env | cut -d'=' -f2)

# Test authentication
curl -X POST \
  -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/initialize
```

**Expected Output:**
```
HTTP/1.1 200 OK
{"jsonrpc":"2.0","result":{"version":"..."},"id":"..."}
```

**Failure Cases to Test:**
- Missing Authorization header → should return 401
- Invalid token → should return 401
- Valid token → should return 200

**Status:** ✓ / ✗

---

## Criterion 3: Article Draft Creation

**Requirement:** `create_article_draft` tool can create new article drafts.

**Verification Steps:**

```bash
# Test via Service
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$articleService = \$container->get('article_service');

\$result = \$articleService->createDraft(
    'Test Article',
    'test-article-slug',
    'This is test content for the article'
);

echo json_encode(\$result, JSON_PRETTY_PRINT);
" | jq .

# Expected:
# {
#   "ok": true,
#   "message": "Article draft created",
#   "article_id": 1
# }

# Verify in database
mysql website_ops -e "SELECT id, title, status FROM articles WHERE id = 1;"
```

**Expected Output:**
- `ok`: true
- `message`: "Article draft created"
- `article_id`: integer > 0
- Database row exists with `status = 'draft'`

**Status:** ✓ / ✗

---

## Criterion 4: Article Publishing

**Requirement:** `publish_article` tool can change article status to published and set published_at timestamp.

**Verification Steps:**

```bash
# Create a draft first (from Criterion 3)
# Then publish it
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$articleService = \$container->get('article_service');

\$result = \$articleService->publishArticle(1);

echo json_encode(\$result, JSON_PRETTY_PRINT);
" | jq .

# Expected:
# {
#   "ok": true,
#   "message": "Article published",
#   "article_id": 1
# }

# Verify in database
mysql website_ops -e "SELECT id, status, published_at FROM articles WHERE id = 1;"
```

**Expected Output:**
- `ok`: true
- `message`: "Article published"
- Database: `status = 'published'` and `published_at` is set to current timestamp

**Status:** ✓ / ✗

---

## Criterion 5: Article Snapshot with Relations

**Requirement:** `ops://article/{articleId}/snapshot` resource returns article with category and tags.

**Verification Steps:**

```bash
# Ensure article exists with relations
# Assign tags to article (from Criterion 8)
# Then read snapshot

php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$articleService = \$container->get('article_service');

\$result = \$articleService->getArticleSnapshot(1);

echo json_encode(\$result, JSON_PRETTY_PRINT);
" | jq .

# Expected structure:
# {
#   "ok": true,
#   "article": {
#     "id": 1,
#     "title": "...",
#     "slug": "...",
#     "status": "published",
#     "category_name": "...",
#     "category_slug": "...",
#     "tags": [
#       {"id": 1, "name": "AI", "slug": "ai", "tag_type": "topic", ...},
#       ...
#     ]
#   }
# }
```

**Expected Output:**
- `ok`: true
- `article` contains all fields
- `category_name` and `category_slug` are present (even if null)
- `tags` array includes related tags with full metadata

**Status:** ✓ / ✗

---

## Criterion 6: Category Snapshot with SEO Data

**Requirement:** `ops://category/{slug}/snapshot` resource returns category with SEO metadata.

**Verification Steps:**

```bash
# Ensure category exists and has SEO data
# (setup from Criterion 9)

php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$categoryService = \$container->get('category_service');

\$result = \$categoryService->getCategorySnapshotBySlug('technology');

echo json_encode(\$result, JSON_PRETTY_PRINT);
" | jq .

# Expected structure:
# {
#   "ok": true,
#   "category": {
#     "id": 1,
#     "name": "Technology",
#     "slug": "technology",
#     "description": "...",
#     "meta_title": "...",
#     "meta_description": "...",
#     "og_title": "...",
#     "og_description": "...",
#     "og_image_url": "...",
#     "h1_title": "...",
#     "intro_copy": "...",
#     "robots_directive": "..."
#   }
# }
```

**Expected Output:**
- `ok`: true
- `category` contains all base fields
- SEO fields (meta_title, meta_description, og_*, h1_title, intro_copy) are present

**Status:** ✓ / ✗

---

## Criterion 7: Tag Library Query

**Requirement:** `search_master_tags` tool can search tag library and find both tags and aliases.

**Verification Steps:**

```bash
# Setup: Create tag library and tags
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$db = \$container->get('pdo');

// Create library
\$db->exec(\"INSERT INTO tag_libraries (code, name) VALUES ('general', 'General')\");
// Create tags
\$db->exec(\"INSERT INTO tags (library_id, name, slug, tag_type) VALUES (1, 'Artificial Intelligence', 'ai', 'topic')\");
\$db->exec(\"INSERT INTO tags (library_id, name, slug, tag_type) VALUES (1, 'Search Engine Optimization', 'seo', 'topic')\");
// Create aliases
\$db->exec(\"INSERT INTO tag_aliases (tag_id, alias_name, alias_slug) VALUES (1, 'Machine Learning', 'ml')\");

echo 'Setup complete' . PHP_EOL;
"

# Test search
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$tagService = \$container->get('tag_library_service');

\$result = \$tagService->searchTags('AI');

echo json_encode(\$result, JSON_PRETTY_PRINT);
" | jq .

# Expected:
# {
#   "ok": true,
#   "query": "AI",
#   "count": 2,
#   "results": [
#     {"id": 1, "name": "Artificial Intelligence", "match_type": "tag", ...},
#     {"id": 1, "name": "...", "alias_name": "Machine Learning", "match_type": "alias", ...}
#   ]
# }
```

**Expected Output:**
- `ok`: true
- `query`: search term entered
- `count`: >= 1
- `results` includes both tag matches and alias matches
- Each result has `match_type` ("tag" or "alias")

**Status:** ✓ / ✗

---

## Criterion 8: Article Tag Assignment

**Requirement:** `assign_article_tags` tool can assign tags to an article (replaces existing).

**Verification Steps:**

```bash
# Prerequisite: Article and tags exist

php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$tagService = \$container->get('tag_library_service');

// Assign tags [1, 2] to article 1
\$result = \$tagService->assignArticleTags(1, [1, 2]);

echo json_encode(\$result, JSON_PRETTY_PRINT);
" | jq .

# Expected:
# {
#   "ok": true,
#   "message": "Article tags assigned",
#   "article_id": 1,
#   "tag_count": 2
# }

# Verify in database
mysql website_ops -e \"SELECT tag_id FROM article_tags WHERE article_id = 1;\"
# Expected: tag_id 1 and 2

# Test replacement: assign different tags
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$tagService = \$container->get('tag_library_service');

// Replace with [2] only
\$result = \$tagService->assignArticleTags(1, [2]);
" > /dev/null

# Verify replacement
mysql website_ops -e \"SELECT tag_id FROM article_tags WHERE article_id = 1;\"
# Expected: only tag_id 2
```

**Expected Output:**
- `ok`: true
- `message`: "Article tags assigned"
- `article_id`: correct ID
- `tag_count`: correct count
- Database reflects exactly the assigned tags (not merged)

**Status:** ✓ / ✗

---

## Criterion 9: Category SEO Update

**Requirement:** `upsert_category_seo` tool can write SEO metadata for a category.

**Verification Steps:**

```bash
# Prerequisite: Category exists

php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$categoryService = \$container->get('category_service');

// Upsert SEO data
\$result = \$categoryService->upsertCategorySeo(1, [
    'meta_title' => 'Technology - Latest Articles & News',
    'meta_description' => 'Explore cutting-edge technology articles',
    'og_title' => 'Technology',
    'og_description' => 'Latest tech insights',
    'og_image_url' => 'https://example.com/tech.jpg',
    'h1_title' => 'Technology Hub',
    'intro_copy' => 'Welcome to our technology section'
]);

echo json_encode(\$result, JSON_PRETTY_PRINT);
" | jq .

# Expected:
# {
#   "ok": true,
#   "message": "Category SEO updated",
#   "category_id": 1
# }

# Verify in database
mysql website_ops -e \"SELECT meta_title, meta_description FROM category_seo WHERE category_id = 1;\"
# Expected: values match what was upserted

# Test update (should replace, not merge)
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$categoryService = \$container->get('category_service');

\$result = \$categoryService->upsertCategorySeo(1, [
    'meta_title' => 'Updated Title Only'
]);
" > /dev/null

# Verify partial update
mysql website_ops -e \"SELECT meta_title, meta_description FROM category_seo WHERE category_id = 1;\"
```

**Expected Output:**
- `ok`: true
- `message`: "Category SEO updated"
- `category_id`: correct ID
- Database: SEO record created (insert) or updated (update)
- Partial updates work correctly

**Status:** ✓ / ✗

---

## Criterion 10: Content Health Resource

**Requirement:** `ops://dashboard/content-health` resource returns accurate SEO audit summary.

**Verification Steps:**

```bash
# Populate test data (articles without SEO, categories without SEO, drafts)

php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$auditService = \$container->get('seo_audit_service');

\$result = \$auditService->contentHealthSummary();

echo json_encode(\$result, JSON_PRETTY_PRINT);
" | jq .

# Expected structure:
# {
#   "ok": true,
#   "summary": {
#     "articles_missing_seo": 2,
#     "categories_missing_seo": 1,
#     "draft_articles": 1,
#     "published_articles": 3,
#     "total_categories": 2,
#     "health_score": 75
#   }
# }
```

**Expected Output:**
- `ok`: true
- `summary.articles_missing_seo`: count of published articles without complete SEO
- `summary.categories_missing_seo`: count of categories without SEO record
- `summary.draft_articles`: count of draft status articles
- `summary.published_articles`: count of published articles
- `summary.total_categories`: count of active categories
- `summary.health_score`: 0-100 integer reflecting SEO completeness

**Verification:**
```bash
# Manually verify counts match database
mysql website_ops -e "
  SELECT
    (SELECT COUNT(*) FROM articles WHERE status = 'published') as published,
    (SELECT COUNT(*) FROM articles WHERE status = 'draft') as drafts,
    (SELECT COUNT(*) FROM categories WHERE is_active = 1) as categories,
    (SELECT COUNT(*) FROM articles a
     LEFT JOIN category_seo cs ON a.category_id = cs.category_id
     WHERE a.status = 'published' AND (a.meta_title IS NULL OR a.meta_description IS NULL)) as missing_seo
;"
```

**Status:** ✓ / ✗

---

## Criterion 11: Production Deployment Configuration

**Requirement:** Nginx and Supervisor configurations enable production deployment.

**Verification Steps:**

```bash
# Check Nginx config exists and is valid
test -f config/nginx.conf.example && echo "✓ Nginx config exists"

# Check Supervisor config exists
test -f config/supervisor.conf.example && echo "✓ Supervisor config exists"

# Validate Nginx syntax (after installing Nginx)
nginx -t 2>&1 | grep -q "successful" && echo "✓ Nginx syntax valid"

# Verify Supervisor can parse config
supervisord -c config/supervisor.conf.example --nodaemon 2>&1 | head -1 && echo "✓ Supervisor config valid"

# Check deployment documentation
test -f DEPLOYMENT.md && echo "✓ DEPLOYMENT.md exists"
grep -q "Nginx reverse proxy" DEPLOYMENT.md && echo "✓ Deployment docs complete"
```

**Expected Outputs:**
- `✓ Nginx config exists`
- `✓ Supervisor config exists`
- `✓ Nginx syntax valid`
- `✓ Supervisor config valid`
- `✓ DEPLOYMENT.md exists`
- `✓ Deployment docs complete`

**Status:** ✓ / ✗

---

## Criterion 12: Testing Documentation

**Requirement:** README and TESTING.md provide complete local and remote test procedures.

**Verification Steps:**

```bash
# Check files exist
test -f README.md && echo "✓ README.md exists"
test -f TESTING.md && echo "✓ TESTING.md exists"

# Check README contains setup instructions
grep -q "Local Development" README.md && echo "✓ README has local setup"
grep -q "Quick Start" README.md && echo "✓ README has quick start"

# Check TESTING contains examples
grep -q "STDIO" TESTING.md && echo "✓ TESTING covers STDIO"
grep -q "HTTP" TESTING.md && echo "✓ TESTING covers HTTP"
grep -q "curl" TESTING.md && echo "✓ TESTING has curl examples"
grep -q "ArticleService" TESTING.md && echo "✓ TESTING covers services"
grep -q "Acceptance" TESTING.md && echo "✓ TESTING covers acceptance"
```

**Expected Outputs:**
- `✓ README.md exists`
- `✓ TESTING.md exists`
- `✓ README has local setup`
- `✓ README has quick start`
- `✓ TESTING covers STDIO`
- `✓ TESTING covers HTTP`
- `✓ TESTING has curl examples`
- `✓ TESTING covers services`
- `✓ TESTING covers acceptance`

**Status:** ✓ / ✗

---

## Summary Checklist

| # | Criterion | Status |
|---|-----------|--------|
| 1 | STDIO Client Connection | ✓ / ✗ |
| 2 | Remote HTTP with Bearer Token | ✓ / ✗ |
| 3 | Article Draft Creation | ✓ / ✗ |
| 4 | Article Publishing | ✓ / ✗ |
| 5 | Article Snapshot | ✓ / ✗ |
| 6 | Category Snapshot with SEO | ✓ / ✗ |
| 7 | Tag Library Query | ✓ / ✗ |
| 8 | Article Tag Assignment | ✓ / ✗ |
| 9 | Category SEO Update | ✓ / ✗ |
| 10 | Content Health Resource | ✓ / ✗ |
| 11 | Production Deployment Config | ✓ / ✗ |
| 12 | Testing Documentation | ✓ / ✗ |

---

## Sign-Off

**Project Completion Status:** All 12 criteria must be marked ✓

**Tested By:** [Name]
**Date:** [YYYY-MM-DD]
**Environment:** [local/staging/production]

**Sign-Off:** ___________________

---

## Notes for Future Phases

- Replace stub implementations in InfraService with real sitemap and cache management
- Integrate with real OAuth2.1 flow for advanced security
- Add permission-based scope system for multi-tenant support
- Implement job queue for long-running batch operations
- Add metrics and monitoring dashboards

## Known Environment Quirks

Issues observed during the 2026-04-25 acceptance run that require
user-side handling. See `docs/brainstorms/2026-04-23-acceptance-results.md`
Defect List (D3, D4) for detailed context.

### MySQL 8 first-run init vs healthcheck race (D3)

`docker-compose.yml` declares `mysqladmin ping` as the healthcheck. MySQL
8's `mysql:8.0` image flips the ping response to healthy while its first-
run init-db routine is still running in the background. Against a fresh
`./docker/mysql-data/` volume, `bin/acceptance.sh` can race this window
and fail the first migrate with `2006 MySQL server has gone away`.

**Workaround (run once after `docker compose down -v` or first setup):**

```bash
docker compose up -d
# Wait ~90-120 s for init-db to finish. You can tail logs:
docker compose logs -f mysql   # wait for "ready for connections" TWICE
# Then Ctrl-C, and run the pipeline:
bash bin/acceptance.sh
```

Subsequent runs against the same data volume do not hit the race.

A proper fix (harden the orchestrator wait loop with a `SELECT 1` probe
after the healthcheck flips green) is tracked for a follow-up.

### Windows PHP 8.3 installed via winget — empty php.ini (D4)

`winget install PHP.PHP.8.3` installs PHP without a default `php.ini` and
with no extensions loaded. `composer install` and the acceptance pipeline
need several (openssl, pdo_mysql, mbstring, curl, fileinfo, sockets).

**Setup:**

```bash
php --ini   # find the configured INI path; create the file if missing
# Add these extension lines (remove leading ; if present):
#   extension=openssl
#   extension=pdo_mysql
#   extension=mbstring
#   extension=curl
#   extension=fileinfo
#   extension=sockets
# And set a reasonable extension_dir if it isn't implied by the binary
# layout (winget default: C:\Program Files\PHP\ext).
```

Verify with `php -m` (should list the modules above). This is
Windows-winget-specific; the bundled XAMPP / Laragon / Scoop PHP
distributions usually ship a working `php.ini`.
