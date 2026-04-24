---
date: 2026-04-23
topic: acceptance-results
plan: docs/plans/2026-04-23-001-feat-acceptance-validation-pipeline-plan.md
status: TEMPLATE — fill in during/after bash bin/acceptance.sh
---

# Acceptance Results — Website Ops MCP (2026-04-23)

> 填表指引：`<TBD>` 標記處於執行時填入。HOW = 直接從 `bash bin/acceptance.sh` 輸出逐段複製 Expected / Actual。

## Environment

| 欄位 | 值 |
|------|-----|
| OS | Windows 11 Home 10.0.26200 |
| Docker Desktop version | 28.5.1 (Compose v2.40.0-desktop.1) |
| MySQL image | `mysql:8.0` |
| PHP version | 8.3.30 (NTS Visual C++ 2019 x64, built 2026-01-13) |
| composer status | latest.phar at `~/AppData/Roaming/Composer/latest.phar` (invoked via `php <phar> install --ignore-platform-req=php`; system PATH 無 composer) |
| Fallback used? | no — Docker Compose path worked |
| Acceptance run timestamp (UTC) | 2026-04-24T17:13:58Z (pipeline start) / 2026-04-24T17:14:17Z (complete) |
| Branch / commit | `feat/acceptance-validation-pipeline` / `d72c7ee` |

## Pre-flight

- [x] bash 環境可用（`$BASH_VERSION` = 5.2.37(1)-release）
- [x] `vendor/autoload.php` 存在（composer install 產出 ~80 packages 含 phpunit dev deps）
- [x] `.env` 存在且通過 strong-key gate（MCP_API_KEY len=64 hex）
- [x] PHP ≥ 8.1（actual 8.3.30）
- [x] `docker compose up -d` healthy — 本次 final run 為 0s（container 已由人工 pre-warm 保留 running；若從 zero 啟動+fresh data dir，healthcheck 報 healthy ≈ 82–93 s，但 mysqld 仍在 init 重啟階段，需額外 ~10 s 才真 ready — see Defect D1）

## R3: Migration Idempotency

- [x] First migrate 成功（10 CREATE / INDEX statements executed on `001_create_tables.sql`）
- [x] Second migrate 成功（idempotent — `IF NOT EXISTS` 全部 no-op）
- [x] `diff /tmp/schema-a.txt /tmp/schema-b.txt` 空集合 — **evidence**: orchestrator log 印 `schema A == B (migrate idempotent)`；snapshot 每側 rows 相同（見 pipeline-run.log line 67 / equivalent for B）

## 12 Criteria Results

| # | Criterion | Expected | Actual | Pass/Fail | Notes |
|---|-----------|----------|--------|-----------|-------|
| 1 | STDIO client connect | Tools=10, Resources=5, Prompts=3 | Tools=10, Resources=5, Prompts=3 | PASS | in-process count matched exactly |
| 2 | HTTP Bearer token config | MCP_API_KEY non-empty ∧ != default | MCP_API_KEY len=64 (hex), passes strong-key gate | PASS | actual round-trip 401/200 covered in curl smoke #1/#2 below |
| 3 | Article draft creation | createDraft → ok=true, id>0, status='draft' | Article ID=4, status='draft' | PASS | DB spot-check deferred (see section below) |
| 4 | Article publishing | 取第一 draft → publish → status='published', published_at NOT NULL | Article ID=1, status='published', published_at=2026-04-24 17:14:09 | PASS | — |
| 5 | Article snapshot id=2 | getArticleSnapshot(2) → title='Complete Article with SEO', category='Technology', tags=AI+SEO | Article ID=2, Title='Complete Article with SEO', Category='Technology', Tags=2 | PASS | tag count matched; name-level verification deferred to spot-check |
| 6 | Category snapshot | getCategorySnapshotBySlug('technology') → category.name='Technology' | Category='Technology', slug='technology', SEO fields present=0 | PASS | SEO fields=0 is pre-C9 state (expected) |
| 7 | Tag library search | searchTags('AI') count > 0 | Libraries=1, search 'AI' results=1 | PASS | — |
| 8 | Article tag assignment | assignArticleTags(id, [1,2]) → DB count == 2 | Article ID=1, Tags assigned=2 | PASS | DB spot-check deferred |
| 9 | Category SEO update | upsertCategorySeo(1, ...) → category_seo.meta_title='Technology Hub' | Category ID=1, SEO data updated | PASS | script echoes "SEO data updated"; field-level DB verify deferred |
| 10 | Content health summary | ok=true ∧ is_int(health_score) | articles_missing_seo=2, categories_missing_seo=0, health_score=66 | PASS | pre-harness curl step 4 showed health_score=25 (3 missing items) → post-C9 harness shows 66 (1 missing) — confirms C9 side-effect raised score; SILENT-PASS risk **not triggered** this run |
| 11 | Deployment config files | config/nginx.conf.example, config/supervisor.conf.example, DEPLOYMENT.md 皆存在 | all 3 present | PASS | file-existence only |
| 12 | Testing docs | README.md, TESTING.md, ACCEPTANCE.md 皆存在 + README 含 'Quick Start' | all 3 present; README 'Quick Start' substring check ok | PASS | file-existence + substring grep only |

## HTTP Curl Smoke (Unit 5 — R8 / R11)

Evidence files: `docs/acceptance-evidence/curl-*.log`（**已 sed-redact Authorization，禁止外傳前仍建議人工檢查**）

| # | 步驟 | Expected | Actual HTTP | Pass/Fail |
|---|------|----------|-------------|-----------|
| 1 | 401 negative（無 Bearer） | HTTP 401 + `"error":"Unauthorized"` | 401, body `{"error":"Unauthorized"}` | PASS |
| 2 | tools/list 正向 | HTTP 200 + `"tools":[...]` length == 10 | 200, tools array len=10 (names: create_article_draft, publish_article, find_articles_missing_seo, find_categories_missing_seo, upsert_category_seo, search_master_tags, assign_article_tags, rebuild_sitemap, purge_category_cache, purge_article_cache) | PASS |
| 3 | tools/call `find_articles_missing_seo` | HTTP 200 + `"ok":true` | 200, `"ok":true`, count=2 (articles id=2 missing og-*, id=3 missing all SEO) | PASS |
| 4 | resources/read `ops://dashboard/content-health` | HTTP 200 + `"health_score"` 欄位存在 | 200, `health_score=25` (pre-C9 state — articles_missing_seo=1, categories_missing_seo=1, draft=1, published=2) | PASS |

## STDIO Round-trip (Unit 4 — R7)

| # | Request | Expected | Actual | Pass/Fail |
|---|---------|----------|--------|-----------|
| 1 | initialize | result.protocolVersion string | protocolVersion=`2024-11-05` | PASS |
| 2 | tools/list | result.tools len == 10 | tools=10 | PASS |
| 3 | resources/list | result.resources len == 5 | resources=5 | PASS |

## Manual Spot-check Results ✱

> 跑完 `bin/acceptance.sh` 後，於 MySQL container 或本地 client 驗證以下：

### C3 — Article draft creation

```sql
SELECT id, slug, title, status
FROM articles
WHERE slug LIKE 'test-article-%'
ORDER BY id DESC LIMIT 1;
```
- Expected: 1 row, `title='Test Article'`, `status='draft'`
- Actual: `<TBD>` — **skipped this round**: requires MySQL shell access; harness already echoed `Article ID=4, status='draft'` which is indirect evidence. See SQL in template above.
- 判定: `<TBD>` — manual spot-check pending (not in scope this round)

### C5 — Article snapshot relations

```sql
SELECT a.id, a.title, c.name AS category_name
FROM articles a LEFT JOIN categories c ON c.id = a.category_id
WHERE a.id = 2;
SELECT t.id, t.name FROM tags t
JOIN article_tags at ON at.tag_id = t.id WHERE at.article_id = 2;
```
- Expected: `id=2 title='Complete Article with SEO' category_name='Technology'`；tags 為 `[AI, SEO]`
- Actual: `<TBD>` — **skipped this round**: harness echoed matching Title/Category/Tags=2 via the service layer, but tag names (AI, SEO) not directly verified via DB join. See SQL in template above.
- 判定: `<TBD>` — manual spot-check pending

### C8 — Article tag assignment

```sql
SELECT tag_id FROM article_tags
WHERE article_id = (SELECT id FROM articles WHERE status='published' ORDER BY id LIMIT 1)
ORDER BY tag_id;
```
- Expected: `1, 2` 恰好兩列
- Actual: `<TBD>` — **skipped this round**: harness echoed `Tags assigned=2`; specific tag_ids not verified directly.
- 判定: `<TBD>` — manual spot-check pending

### C10 — Content health silent-pass audit

- Seed 完成後、C9 之前的狀態：2 篇 published（1 有 SEO、1 無）、1 分類無 SEO → 理論合理區間約 **20–60%**
- C9 執行後：分類 SEO 被建立 → health_score 應上升
- Curl smoke step 4（pre-harness）與 C10（post-C9）會**看到不同數字**，這是期望行為
- Expected: curl step 4 health_score < C10 output
- Actual: curl step 4 = 25 (pre-C9, articles_missing_seo=1 + categories_missing_seo=1 + draft=1); C10 = 66 (post-C9, articles_missing_seo=2 + categories_missing_seo=0)
- 判定: PASS — 25 < 66, gradient direction correct and gap is 41 points. Not all-100 and not all-0, so silent-pass risk **did not materialize** this run.

## Defect List

| ID | Severity | Description | Blocking? | Localised? (single file/diff<N) | Action |
|----|----------|-------------|-----------|-------------------------------|--------|
| D1 | P0 (fixed mid-run) | `database/migrate.php` statement-splitter bug: file-level `-- comment` lines caused the entire CREATE block (up to first `;`) to be filtered out as a comment. First symptom was `snapshot rows: 0` (no tables created) followed by seed `SQLSTATE[3D000] No database selected` (because `TRUNCATE tag_libraries` had no tables). | yes | yes (single preg_replace in `database/migrate.php` lines 43-47) | **FIXED mid-run** — added `preg_replace('/^\s*--[^\n]*\n/m', '', $sql)` to strip comment lines before split. Re-ran pipeline end-to-end and got EXIT_CODE=0. **Needs commit review by maintainer.** |
| D2 | P0 (fixed mid-run in local .env) | `.env.example` ships `DB_DSN=mysql:host=127.0.0.1;dbname=...;charset=...` **unquoted**. `bash source .env` under `set -a` treats `;` as command separator, so `$DB_DSN` ended up as just `mysql:host=127.0.0.1` — which connects but selects no DB, hence `SQLSTATE[3D000] 1046 No database selected` on any `exec(CREATE ...)`. | yes | yes (quote one line in .env.example) | **FIXED locally in .env** by wrapping the value in double quotes. **`.env.example` still ships the broken form** — any fresh user hitting `cp .env.example .env` without re-quoting will repro. Maintainer should patch `.env.example` line 8. |
| D3 | P0' (workaround-required) | `docker-compose.yml` healthcheck (`mysqladmin ping`) flips to `healthy` while MySQL 8 is still in first-run init-db phase. Orchestrator trusts this flag and immediately runs migrate, which fails with `2006 MySQL server has gone away` (first run) or `1130 Host '172.20.0.1' not allowed` (on retry without cleaning bind-mount data). Reproduces on **any fresh `./docker/mysql-data` directory**. | yes (first run only) | no (multi-factor: healthcheck tuning + orchestrator wait loop + bind-mount persistence) | **WORKAROUND**: pre-warm the container once (let init complete ~90 s + ~10 s settle), then run `bash bin/acceptance.sh`. Orchestrator then sees `MySQL healthy after 0s` and succeeds. **Recommended fix (not applied this round)**: strengthen the wait loop to also verify a successful `SELECT 1` via mysql client, not just healthcheck flag. Or add a `sleep 15` after healthy to cover init-db restart. |
| D4 | non-blocking (environment) | Windows PHP 8.3.30 from winget ships **no php.ini** and **no loaded extensions** by default. Required extensions (openssl, pdo_mysql, mbstring, curl, fileinfo, sockets) must be manually enabled. | yes (initial setup) | yes | **FIXED locally** by writing a minimal `php.ini` inside the winget PHP dir enabling the needed extensions. Document this in README or ACCEPTANCE.md under "Windows prerequisites" so next operator doesn't rediscover it. |
| D5 | non-blocking (observability) | Seed `id=2` "Complete Article with SEO" was created with `og_title=NULL` (criterion C3 curl output shows `missing_og_title=1, missing_og_description=1, missing_og_image=1` for that row). Name implies full-SEO but seed is only meta-complete, not OG-complete. | no | yes (bin/seed-test-data.php) | **defer** — either rename the article to "Article with Meta SEO" or fill og_* fields. Low priority; test still passes because C5 only checks title/category/tags. |

> **Predicted candidates**（planning 階段已識別，acceptance 執行時驗證）：
> - ~~McpServer.php line 54/132/181/237 `catch (Exception)` 缺 import~~ → Unit 0 預修，**不應再出現**
> - README.md line 39 誤導指向 `php mcp/http-server.php`（dead code）→ 下輪處理
> - `bin/run-acceptance-tests.sh` 只 cover 4/12 criteria → 已加 deprecation header；下輪決定刪除或合併
> - `mcp/http-server.php` 整個檔案是 dead code → 下輪決定刪除
> - Service 層 `CategoryService::upsertCategorySeo` 無 column allow-list（low-risk injection vector；非本輪）

## Next Round: 接真實 CMS 工作清單（Success Criteria #4）

> 以下由 acceptance 結果逐項評估後填入具體計畫建議。

1. **Schema diff：當前 8 張表 vs 本人實際 CMS**
   - 本輪 schema：articles / categories / category_seo / tag_libraries / tags / tag_aliases / article_tags / category_seo_templates
   - 實際 CMS table 清單：`<TBD>`
   - 欄位落差項目：`<TBD>`
   - 決策：(a) 改本專案 schema 對齊 CMS / (b) 在本專案前面加 adapter / (c) 放棄本 schema，重新 model — `<TBD>`
2. **MCP protocol version 對齊**
   - 目前宣告版本：`2024-11-05`（`src/Mcp/McpServer.php`）
   - Claude Desktop / Cursor 最新要求版本：`<TBD>`
   - 若不相容，最小改動範圍：`<TBD>`
3. **真 MCP client 接入驗證**
   - STDIO：Claude Desktop config 範本 + STDOUT 清潔性驗證（`.ai-memory/feedback_mcp_development.md` 警告：任何 STDOUT 污染會壞 handshake）
   - HTTP：若未來接 HTTP MCP client，`ops://` resource URI scheme 是否需要調整
4. **Security hardening**
   - `mcp/handler.php`：`$token !== $apiKey` → 改 `hash_equals($apiKey, $token)`（constant-time）
   - 評估是否需 rate limiting（看真實 target 是否暴露在 LAN）
5. **Audit log 設計**
   - 哪些 tool 需 audit（建議：所有 write tools = create_article_draft / publish_article / assign_article_tags / upsert_category_seo）
   - Log shape 與 retention policy：`<TBD>`
6. **Unpublish / archive tool**
   - 語意：unpublish（回 draft）vs archive（軟刪除）vs delete（不做）
   - 對 SEO / sitemap 的副作用：`<TBD>`
7. **清理 dead code**
   - `mcp/http-server.php` 刪除 + README line 39 修正
   - `bin/run-acceptance-tests.sh` 刪除或合併進 `bin/acceptance.sh`
8. **Freeze seed 的路徑依賴成本**
   - C5/C8/C9 硬編的 id 在下輪 schema 對齊時會連帶需要重寫 — 建議與 #1 合併處理

## 簽名

Acceptance executed by: CTO-dispatched agent (Claude Code, Opus 4.7)
Date: 2026-04-25
Overall verdict: **12/12 criteria green after mid-run fixes**; 5 defects filed (D1/D2 P0 were blocker bugs fixed in the working tree to get the pipeline green — require maintainer commit review before the run can be treated as fully reproducible; D3 P0' is an environment race workaround; D4/D5 are non-blocking).
