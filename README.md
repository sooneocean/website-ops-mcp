# Website Operations MCP Server

A complete MCP (Model Context Protocol) service layer for PHP-based website operations, enabling AI clients to safely manage articles, categories, tags, and SEO metadata.

## Project Status

**Phase A: Foundation (In Progress)**
- [x] PSR-4 autoloading
- [x] PDO injection container
- [x] Directory structure
- [ ] MCP SDK integration
- [ ] STDIO server implementation
- [ ] HTTP server implementation

**Phase B: Database Schema** (Pending)
**Phase C: Service Layer** (Pending)
**Phase D: MCP Elements** (Pending)
**Phase E: Deployment** (Pending)
**Phase F: Validation & Testing** (Pending)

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

## Testing

```bash
# Run tests
php vendor/bin/phpunit tests/

# Test STDIO server (local development)
php mcp/stdio-server.php

# Test HTTP server (production mode)
php mcp/http-server.php
```

## Documentation

See `codex_mcp_website_ops_spec.md` for detailed specification including:
- Database schema
- Service layer requirements
- MCP implementation details
- Deployment instructions
- Acceptance criteria

## License

Proprietary
