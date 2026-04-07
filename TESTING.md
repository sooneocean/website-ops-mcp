# Testing Guide: Website Operations MCP Server

This guide explains how to test the MCP server locally and in production environments.

## Local Development Setup

### Prerequisites

- PHP 8.1+
- Composer
- MySQL 8.0+ or Docker with MySQL image
- Git

### Step 1: Clone and Setup

```bash
# Clone repository
git clone https://github.com/your-company/website-ops-mcp.git
cd website-ops-mcp

# Install dependencies
composer install

# Copy environment
cp .env.example .env
```

### Step 2: Configure Local Database

Option A: Using local MySQL

```bash
# Create database
mysql -u root -e "CREATE DATABASE IF NOT EXISTS website_ops_local;"
mysql -u root -e "CREATE USER 'local_dev'@'localhost' IDENTIFIED BY 'local_dev_password';"
mysql -u root -e "GRANT ALL PRIVILEGES ON website_ops_local.* TO 'local_dev'@'localhost';"
mysql -u root -e "FLUSH PRIVILEGES;"

# Update .env
sed -i 's/DB_DSN=.*/DB_DSN=mysql:host=127.0.0.1;dbname=website_ops_local;charset=utf8mb4/' .env
sed -i 's/DB_USER=.*/DB_USER=local_dev/' .env
sed -i 's/DB_PASS=.*/DB_PASS=local_dev_password/' .env
```

Option B: Using Docker MySQL

```bash
# Start MySQL container
docker run --name website_ops_mysql -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=website_ops_local -p 3306:3306 -d mysql:8

# Update .env to use container
sed -i 's/DB_USER=.*/DB_USER=root/' .env
sed -i 's/DB_PASS=.*/DB_PASS=root/' .env
```

### Step 3: Run Database Migrations

```bash
# Execute migrations
php database/migrate.php

# Verify tables
mysql -u local_dev -p website_ops_local -e "SHOW TABLES;"
```

Expected output: 8 tables created
- articles
- categories
- category_seo
- tag_libraries
- tags
- tag_aliases
- article_tags
- category_seo_templates

### Step 4: Seed Sample Data (Optional)

```bash
# Create seed script to populate test data
php -r "
require 'vendor/autoload.php';
\$config = require 'config/mcp.php';
\$pdo = new PDO(\$config['db']['dsn'], \$config['db']['user'], \$config['db']['pass']);

// Create tag library
\$stmt = \$pdo->prepare('INSERT INTO tag_libraries (code, name) VALUES (?, ?)');
\$stmt->execute(['general', 'General Tags']);

// Create sample tags
\$stmt = \$pdo->prepare('INSERT INTO tags (library_id, name, slug, tag_type) VALUES (?, ?, ?, ?)');
\$stmt->execute([1, 'AI', 'ai', 'topic']);
\$stmt->execute([1, 'SEO', 'seo', 'topic']);
\$stmt->execute([1, 'Marketing', 'marketing', 'topic']);

// Create sample category
\$stmt = \$pdo->prepare('INSERT INTO categories (name, slug) VALUES (?, ?)');
\$stmt->execute(['Technology', 'technology']);

echo 'Sample data inserted.' . PHP_EOL;
"
```

---

## STDIO MCP Server Testing (Local)

### Start STDIO Server

```bash
php mcp/stdio-server.php
```

The server will output initialization messages to STDERR and wait for MCP requests on STDIN.

### Test with MCP Client

Use any MCP-compatible client to test locally:

```bash
# Option 1: Direct PHP test client
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$tools = \$container->get('article_service');
echo json_encode(\$tools->listRecentArticles(5), JSON_PRETTY_PRINT);
"

# Option 2: Using MCP SDK (if available)
# See MCP documentation for client implementations
```

---

## HTTP MCP Server Testing (Remote)

### Start HTTP Server

```bash
# Start HTTP server (binds to 127.0.0.1:8080)
php mcp/http-server.php
```

You should see log output indicating the server is running.

### Test with curl

```bash
# Get Bearer token from .env
TOKEN=$(grep MCP_API_KEY .env | cut -d'=' -f2)
echo "Using token: $TOKEN"

# Test MCP initialization
curl -X POST \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  http://127.0.0.1:8080/mcp/initialize

# Test listing tools
curl -X GET \
  -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/tools/list

# Test listing resources
curl -X GET \
  -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/resources/list

# Test listing prompts
curl -X GET \
  -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/prompts/list
```

---

## Service Layer Unit Tests

### ArticleService

```bash
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$articleService = \$container->get('article_service');

// Create draft
\$result = \$articleService->createDraft(
    'Test Article',
    'test-article',
    'This is test content'
);
echo 'Create Draft: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;

// List recent articles
\$result = \$articleService->listRecentArticles(5);
echo 'List Articles: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;

// Get snapshot
\$result = \$articleService->getArticleSnapshot(1);
echo 'Article Snapshot: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;

// Publish
\$result = \$articleService->publishArticle(1);
echo 'Publish Article: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;
"
```

### CategoryService

```bash
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$categoryService = \$container->get('category_service');

// Find categories missing SEO
\$result = \$categoryService->findCategoriesMissingSeo();
echo 'Categories Missing SEO: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;

// Upsert category SEO
\$result = \$categoryService->upsertCategorySeo(1, [
    'meta_title' => 'Technology - Latest Articles',
    'meta_description' => 'Explore technology articles and news'
]);
echo 'Upsert Category SEO: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;
"
```

### TagLibraryService

```bash
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$tagService = \$container->get('tag_library_service');

// List libraries
\$result = \$tagService->listLibraries();
echo 'Tag Libraries: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;

// List tags by library
\$result = \$tagService->listTagsByLibraryCode('general');
echo 'Tags in General Library: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;

// Search tags
\$result = \$tagService->searchTags('AI');
echo 'Search Results: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;

// Assign tags
\$result = \$tagService->assignArticleTags(1, [1, 2]);
echo 'Assign Tags: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;
"
```

### SeoAuditService

```bash
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$auditService = \$container->get('seo_audit_service');

// Find articles missing SEO
\$result = \$auditService->findArticlesMissingSeo();
echo 'Articles Missing SEO: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;

// Content health summary
\$result = \$auditService->contentHealthSummary();
echo 'Content Health: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;
"
```

### InfraService

```bash
php -r "
require 'vendor/autoload.php';
\$container = require 'src/bootstrap.php';
\$infraService = \$container->get('infra_service');

// Rebuild sitemap
\$result = \$infraService->rebuildSitemap();
echo 'Rebuild Sitemap: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;

// Purge caches
\$result = \$infraService->purgeCategoryCache();
echo 'Purge Category Cache: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;

\$result = \$infraService->purgeArticleCache();
echo 'Purge Article Cache: ' . json_encode(\$result, JSON_PRETTY_PRINT) . PHP_EOL;
"
```

---

## MCP Tool Execution Tests

Once HTTP server is running, test each tool:

```bash
TOKEN=$(grep MCP_API_KEY .env | cut -d'=' -f2)

# Test: create_article_draft
curl -X POST \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "tool": "create_article_draft",
    "arguments": {
      "title": "AI and SEO Automation",
      "slug": "ai-seo-automation",
      "content": "How AI is transforming SEO practices..."
    }
  }' \
  http://127.0.0.1:8080/mcp/tools/call

# Test: publish_article
curl -X POST \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "tool": "publish_article",
    "arguments": {
      "article_id": 1
    }
  }' \
  http://127.0.0.1:8080/mcp/tools/call

# Test: find_articles_missing_seo
curl -X POST \
  -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/tools/call \
  -d '{"tool": "find_articles_missing_seo", "arguments": {}}'

# Test: search_master_tags
curl -X POST \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "tool": "search_master_tags",
    "arguments": {"query": "AI"}
  }' \
  http://127.0.0.1:8080/mcp/tools/call
```

---

## MCP Resource Reading Tests

```bash
TOKEN=$(grep MCP_API_KEY .env | cut -d'=' -f2)

# Test: ops://dashboard/content-health
curl -X GET \
  -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/resources/ops%3A%2F%2Fdashboard%2Fcontent-health

# Test: ops://taxonomy/libraries
curl -X GET \
  -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/resources/ops%3A%2F%2Ftaxonomy%2Flibraries

# Test: ops://taxonomy/library/general
curl -X GET \
  -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/resources/ops%3A%2F%2Ftaxonomy%2Flibrary%2Fgeneral

# Test: ops://article/1/snapshot
curl -X GET \
  -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/resources/ops%3A%2F%2Farticle%2F1%2Fsnapshot
```

---

## Production Environment Testing

### Pre-deployment Checks

```bash
# Verify PHP extensions
php -m | grep -E "PDO|mysql|curl|xml|zip|mbstring"

# Check PHP version
php -v

# Test database connectivity
php -r "
\$config = require 'config/mcp.php';
try {
    \$pdo = new PDO(\$config['db']['dsn'], \$config['db']['user'], \$config['db']['pass']);
    echo '✓ Database connection OK' . PHP_EOL;
} catch (Exception \$e) {
    echo '✗ Database error: ' . \$e->getMessage() . PHP_EOL;
    exit(1);
}
"

# Test file permissions
test -r /var/www/html/website-ops-mcp/.env && echo "✓ .env readable"
test -w /var/log/website-ops-mcp && echo "✓ Log directory writable"
```

### Smoke Tests (Post-deployment)

```bash
# Check Supervisor process
sudo supervisorctl status website-ops-mcp

# Check if server is listening
netstat -tulpn | grep 8080

# Check Nginx connectivity
curl -v -H "Authorization: Bearer YOUR_TOKEN" https://mcp.example.com/mcp/initialize

# Check logs for errors
sudo tail -f /var/log/website-ops-mcp/http-server-error.log
```

---

## Acceptance Criteria Checklist

- [ ] STDIO server starts and accepts MCP requests
- [ ] HTTP server binds to 127.0.0.1:8080
- [ ] Bearer Token validation works
- [ ] All 10 tools callable and return structured output
- [ ] All 5 resources readable
- [ ] All 3 prompts listed
- [ ] Article draft creation works
- [ ] Article publishing works
- [ ] Article snapshot returns relations
- [ ] Category snapshot includes SEO data
- [ ] Tag search finds both tags and aliases
- [ ] Tag assignment updates article_tags
- [ ] SEO audit finds missing metadata
- [ ] Content health returns accurate counts
- [ ] Nginx reverse proxy works
- [ ] SSL/TLS certificate valid
- [ ] Supervisor restarts process on crash

---

## Continuous Testing

### Automated Health Check

```bash
#!/bin/bash
TOKEN=$(grep MCP_API_KEY /var/www/html/website-ops-mcp/.env | cut -d'=' -f2)

# Test endpoint accessibility
RESPONSE=$(curl -s -o /dev/null -w "%{http_code}" \
  -H "Authorization: Bearer $TOKEN" \
  https://mcp.example.com/mcp/initialize)

if [ "$RESPONSE" = "200" ]; then
  echo "MCP Server: OK ($RESPONSE)"
else
  echo "MCP Server: DOWN ($RESPONSE)" && exit 1
fi

# Monitor process health
if ps aux | grep -q "[p]hp.*http-server.php"; then
  echo "Process: OK"
else
  echo "Process: DOWN" && exit 1
fi
```

Save as `/usr/local/bin/check-mcp-health.sh` and run via cron:

```bash
# Add to crontab
*/5 * * * * /usr/local/bin/check-mcp-health.sh >> /var/log/mcp-health.log 2>&1
```

---

## Performance Testing

```bash
# Install Apache Bench
sudo apt-get install apache2-utils

# Load test (100 requests, 10 concurrent)
ab -n 100 -c 10 \
  -H "Authorization: Bearer $TOKEN" \
  https://mcp.example.com/mcp/initialize
```

---

## Debugging Tips

1. **Always check logs first**
   ```bash
   sudo tail -f /var/log/website-ops-mcp/http-server-error.log
   ```

2. **Test with minimal payload**
   ```bash
   curl -H "Authorization: Bearer $TOKEN" http://127.0.0.1:8080/mcp/initialize
   ```

3. **Check database directly**
   ```bash
   mysql website_ops -e "SELECT COUNT(*) as article_count FROM articles;"
   ```

4. **Monitor system resources**
   ```bash
   watch -n 1 'ps aux | grep http-server.php'
   ```

