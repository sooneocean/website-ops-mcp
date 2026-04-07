# Website Operations MCP Server

A complete MCP (Model Context Protocol) service layer for PHP-based website operations, enabling AI clients to safely manage articles, categories, tags, and SEO metadata.

## Project Status: ✅ PHASE COMPLETE

All 6 phases complete and ready for acceptance testing:

- [x] **Phase A:** Foundation - MCP framework, DI container, service skeleton
- [x] **Phase B:** Database Schema - 8 tables with migration runner
- [x] **Phase C:** Service Layer - 5 services with business logic
- [x] **Phase D:** MCP Elements - 10 Tools, 5 Resources, 3 Prompts
- [x] **Phase E:** Deployment - Nginx, Supervisor, production config
- [x] **Phase F:** Validation & Testing - 12 acceptance criteria

**See [PROJECT_STATUS.md](PROJECT_STATUS.md) for completion details.**

## Quick Start

### Prerequisites
- PHP 8.1+
- Composer
- MySQL 8.0+

### Local Development

```bash
# Install dependencies
composer install

# Copy environment
cp .env.example .env
# Edit .env with your database credentials

# Start STDIO MCP server (for testing)
php mcp/stdio-server.php

# Or start HTTP MCP server (for remote access)
php mcp/http-server.php
```

## Architecture

```
AI Client (ChatGPT/Cursor/Claude)
    ↓
MCP Client Config
    ↓
Nginx Reverse Proxy (https://mcp.example.com/mcp)
    ↓
HTTP MCP Server (127.0.0.1:8080)
    ├─ WebsiteOpsTools (10 tools)
    ├─ WebsiteOpsResources (5 resources)
    └─ WebsiteOpsPrompts (3 prompts)
    ↓
Service Layer
    ├─ ArticleService
    ├─ CategoryService
    ├─ TagLibraryService
    ├─ SeoAuditService
    └─ InfraService
    ↓
MySQL Database
```

## Capabilities

### Tools
- `create_article_draft` - Create article draft
- `publish_article` - Publish article
- `find_articles_missing_seo` - Audit articles for SEO gaps
- `find_categories_missing_seo` - Audit categories for SEO gaps
- `upsert_category_seo` - Update category SEO metadata
- `search_master_tags` - Search tag library
- `assign_article_tags` - Assign tags to article
- `rebuild_sitemap` - Rebuild site sitemap
- `purge_category_cache` - Clear category cache
- `purge_article_cache` - Clear article cache

### Resources
- `ops://dashboard/content-health` - Content health summary
- `ops://taxonomy/libraries` - Available tag libraries
- `ops://taxonomy/library/{libraryCode}` - Tags in library
- `ops://article/{articleId}/snapshot` - Article snapshot with relations
- `ops://category/{slug}/snapshot` - Category snapshot with SEO

### Prompts
- `generate_article_meta` - Generate article meta tags
- `generate_category_seo` - Generate category SEO content
- `classify_article_with_master_tags` - Suggest tags for article

## Security

- All writes require Bearer Token authentication
- MCP server only binds to 127.0.0.1, Nginx handles external access
- No delete operations exposed
- All operations are auditable

## Acceptance Testing

Run the 12-item acceptance criteria from [ACCEPTANCE.md](ACCEPTANCE.md):

```bash
# Quick test (no database required)
php bin/test-mcp.php

# Full acceptance test suite (requires database)
php database/migrate.php              # Create tables
php bin/seed-test-data.php            # Populate test data
php bin/test-acceptance-criteria.php  # Run all 12 criteria

# Or run the shell script (bash required)
bash bin/run-acceptance-tests.sh
```

## Local Server Testing

### Start STDIO Server (Local Development)
```bash
php mcp/stdio-server.php
```
Reads JSON-RPC requests from STDIN, useful for testing client libraries.

### Start HTTP Server (HTTP Protocol)
```bash
php bin/start-http-server.php
# Server listens on http://127.0.0.1:8080/mcp
```

### Test with curl
```bash
# Get API key
TOKEN=$(grep MCP_API_KEY .env | cut -d'=' -f2)

# List tools
curl -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/tools/list

# Initialize MCP
curl -H "Authorization: Bearer $TOKEN" \
  http://127.0.0.1:8080/mcp/initialize
```

## Documentation

| Document | Purpose |
|----------|---------|
| [PROJECT_STATUS.md](PROJECT_STATUS.md) | Phase completion report and project summary |
| [TESTING.md](TESTING.md) | Local and remote testing guide with examples |
| [DEPLOYMENT.md](DEPLOYMENT.md) | Production deployment with Nginx & Supervisor |
| [ACCEPTANCE.md](ACCEPTANCE.md) | 12 acceptance criteria with verification steps |
| [codex_mcp_website_ops_spec.md](codex_mcp_website_ops_spec.md) | Original specification and requirements |

### Quick Links
- **Getting Started:** See [Quick Start](#quick-start) below
- **Deployment:** [DEPLOYMENT.md](DEPLOYMENT.md)
- **Testing:** [TESTING.md](TESTING.md)
- **Acceptance:** [ACCEPTANCE.md](ACCEPTANCE.md)

## License

Proprietary
