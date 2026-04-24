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
| OS | `<TBD>`（例：Windows 11 23H2） |
| Docker Desktop version | `<TBD>` |
| MySQL image | `mysql:8.0` |
| PHP version | `<TBD>`（`php -v` 輸出） |
| composer status | `<TBD>`（`composer --version`） |
| Fallback used? | no / yes — `<TBD>`（若 Docker 無法起，說明改用 native MySQL + port） |
| Acceptance run timestamp (UTC) | `<TBD>` |
| Branch / commit | `feat/acceptance-validation-pipeline` / `<TBD>` |

## Pre-flight

- [ ] bash 環境可用（`$BASH_VERSION` 有值）
- [ ] `vendor/autoload.php` 存在
- [ ] `.env` 存在且通過 strong-key gate（MCP_API_KEY 長度 ≥ 32 且非預設）
- [ ] PHP ≥ 8.1
- [ ] `docker compose up -d` healthy（幾秒達成：`<TBD>` s）

## R3: Migration Idempotency

- [ ] First migrate 成功
- [ ] Second migrate 成功
- [ ] `diff /tmp/schema-a.txt /tmp/schema-b.txt` 空集合 — **evidence**: `<TBD>`

## 12 Criteria Results

| # | Criterion | Expected | Actual | Pass/Fail | Notes |
|---|-----------|----------|--------|-----------|-------|
| 1 | STDIO client connect | Tools=10, Resources=5, Prompts=3 | `<TBD>` | `<TBD>` | in-process only — R7 real stdio roundtrip 已由 `bin/test-stdio-roundtrip.php` 覆蓋 |
| 2 | HTTP Bearer token config | MCP_API_KEY non-empty ∧ != default | `<TBD>` | `<TBD>` | config-only check；實際 round-trip 見 curl smoke step 1 (401) + step 2 (200) |
| 3 | Article draft creation | createDraft → ok=true, id>0, status='draft' | `<TBD>` | `<TBD>` | manual spot-check ✱ |
| 4 | Article publishing | 取第一 draft → publish → status='published', published_at NOT NULL | `<TBD>` | `<TBD>` | — |
| 5 | Article snapshot id=2 | getArticleSnapshot(2) → title='Complete Article with SEO', category='Technology', tags=AI+SEO | `<TBD>` | `<TBD>` | manual spot-check ✱（hardcoded id） |
| 6 | Category snapshot | getCategorySnapshotBySlug('technology') → category.name='Technology' | `<TBD>` | `<TBD>` | — |
| 7 | Tag library search | searchTags('AI') count > 0 | `<TBD>` | `<TBD>` | — |
| 8 | Article tag assignment | assignArticleTags(id, [1,2]) → DB count == 2 | `<TBD>` | `<TBD>` | manual spot-check ✱（hardcoded tag IDs） |
| 9 | Category SEO update | upsertCategorySeo(1, ...) → category_seo.meta_title='Technology Hub' | `<TBD>` | `<TBD>` | — |
| 10 | Content health summary | ok=true ∧ is_int(health_score) | `<TBD>` | `<TBD>` | **manual spot-check ✱ — silent-pass risk** |
| 11 | Deployment config files | config/nginx.conf.example, config/supervisor.conf.example, DEPLOYMENT.md 皆存在 | `<TBD>` | `<TBD>` | 只檢存在，不檢內容品質 |
| 12 | Testing docs | README.md, TESTING.md, ACCEPTANCE.md 皆存在 + README 含 'Quick Start' | `<TBD>` | `<TBD>` | 同上 |

## HTTP Curl Smoke (Unit 5 — R8 / R11)

Evidence files: `docs/acceptance-evidence/curl-*.log`（**已 sed-redact Authorization，禁止外傳前仍建議人工檢查**）

| # | 步驟 | Expected | Actual HTTP | Pass/Fail |
|---|------|----------|-------------|-----------|
| 1 | 401 negative（無 Bearer） | HTTP 401 + `"error":"Unauthorized"` | `<TBD>` | `<TBD>` |
| 2 | tools/list 正向 | HTTP 200 + `"tools":[...]` length == 10 | `<TBD>` | `<TBD>` |
| 3 | tools/call `find_articles_missing_seo` | HTTP 200 + `"ok":true` | `<TBD>` | `<TBD>` |
| 4 | resources/read `ops://dashboard/content-health` | HTTP 200 + `"health_score"` 欄位存在 | `<TBD>` | `<TBD>` |

## STDIO Round-trip (Unit 4 — R7)

| # | Request | Expected | Actual | Pass/Fail |
|---|---------|----------|--------|-----------|
| 1 | initialize | result.protocolVersion string | `<TBD>` | `<TBD>` |
| 2 | tools/list | result.tools len == 10 | `<TBD>` | `<TBD>` |
| 3 | resources/list | result.resources len == 5 | `<TBD>` | `<TBD>` |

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
- Actual: `<TBD>`
- 判定: `<TBD>`

### C5 — Article snapshot relations

```sql
SELECT a.id, a.title, c.name AS category_name
FROM articles a LEFT JOIN categories c ON c.id = a.category_id
WHERE a.id = 2;
SELECT t.id, t.name FROM tags t
JOIN article_tags at ON at.tag_id = t.id WHERE at.article_id = 2;
```
- Expected: `id=2 title='Complete Article with SEO' category_name='Technology'`；tags 為 `[AI, SEO]`
- Actual: `<TBD>`
- 判定: `<TBD>`

### C8 — Article tag assignment

```sql
SELECT tag_id FROM article_tags
WHERE article_id = (SELECT id FROM articles WHERE status='published' ORDER BY id LIMIT 1)
ORDER BY tag_id;
```
- Expected: `1, 2` 恰好兩列
- Actual: `<TBD>`
- 判定: `<TBD>`

### C10 — Content health silent-pass audit

- Seed 完成後、C9 之前的狀態：2 篇 published（1 有 SEO、1 無）、1 分類無 SEO → 理論合理區間約 **20–60%**
- C9 執行後：分類 SEO 被建立 → health_score 應上升
- Curl smoke step 4（pre-harness）與 C10（post-C9）會**看到不同數字**，這是期望行為
- Expected: curl step 4 health_score < C10 output
- Actual: curl step 4 = `<TBD>`; C10 = `<TBD>`
- 判定: `<TBD>` — 若兩者都 100 或 0，即為 silent-pass defect，記入 defect list

## Defect List

| ID | Severity | Description | Blocking? | Localised? (single file/diff<N) | Action |
|----|----------|-------------|-----------|-------------------------------|--------|
| D1 | `<P0 / P0' / non-blocking>` | `<description>` | `<yes/no>` | `<yes/no>` | `<fix now / defer>` |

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

Acceptance executed by: `<TBD>`
Date: `<TBD>`
Overall verdict: `<TBD>`（all green / N defects found / blocked on fallback / ...）
