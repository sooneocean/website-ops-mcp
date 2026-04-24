---
title: "feat: Acceptance Validation Pipeline"
type: feat
status: active
date: 2026-04-23
origin: docs/brainstorms/2026-04-23-acceptance-validation-requirements.md
---

# feat: Acceptance Validation Pipeline

## Overview

把 6 phase「已標完成但從未實跑」的 website-ops-mcp 從 vibe 狀態拉回現實：建立可重現的 Docker MySQL 環境、驗證 migrate/seed/test 腳本、對 HTTP layer 做真實 round-trip smoke、產出 defect list 與「下一輪接真實 CMS」的最小工作清單。

**本輪不做**：重構 service、接真 MCP client（Claude Desktop / Cursor）、MCP spec 對齊、schema 對齊真實 CMS、audit log、unpublish。這些留給 next round。

## Problem Frame

`.ai-memory/feedback_mcp_development.md` 與 brainstorm 均確認：系統核心邏輯寫好了但沒被真跑過；PROJECT_STATUS.md 綠勾是 vibe 產物。本輪目標是讓 `docker compose up → migrate → seed → smoke → acceptance → curl round-trip` 這條管線在孤立環境可重現跑通，並以「期望值 vs 實際值」對比輸出替代模糊的 pass/fail，避免 silent-pass 又再製一次綠色假象（見 origin §Problem Frame）。

Target 使用者：本人自己的 blog/CMS（schema 對齊留下一輪）。

## Requirements Trace

承接 origin R0~R11（見 `docs/brainstorms/2026-04-23-acceptance-validation-requirements.md`）：

- **Pre-req**（非 origin 要求、review 引入）：McpServer.php `use Exception;` 預修 → Unit 0
- **R0** composer install + PHP 8.1+ platform check → Unit 1（驗證於 Unit 6 pre-flight）
- **R1** docker-compose.yml（MySQL 8 + healthcheck + env vars）→ Unit 1
- **R2** `.env.example` 對齊 Docker DSN → Unit 1
- **R3** migrate.php 二次 idempotent + information_schema diff → Unit 2
- **R4** `bin/test-mcp.php` 無 DB smoke pass → Unit 6 編排
- **R5** seed 對齊 acceptance（**freeze seed contract，調整 R5 描述**）→ Unit 3
- **R6** 12 criteria 輸出「期望 vs 實際」+ 手動抽驗 3 個（C3/C5/C8 加 C10 silent-pass）→ Unit 4
- **R7** STDIO server 真實 roundtrip（**補洞**：criterion 1 未實際 call stdio-server.php）→ Unit 4
- **R8** HTTP round-trip with Bearer（含 401 負向）→ Unit 5
- **R9** `docs/brainstorms/2026-04-23-acceptance-results.md` 報告 → Unit 7
- **R10** P0 二維定義（blocking-and-localised）→ Unit 7（protocol 文件化）
- **R11** curl smoke：`tools/list` + 唯讀 tool + 唯讀 resource → Unit 5

Success Criteria 第 4 條「產出下輪接真實 CMS 工作清單」→ Unit 7 報告必填段落。

## Scope Boundaries

- **不做**：修改 `src/Services/*.php`、`src/Mcp/WebsiteOpsTools.php`、`src/Mcp/WebsiteOpsResources.php`、`src/Mcp/WebsiteOpsPrompts.php`（本輪僅驗收，不動 business logic）
- **不做**：刪除 `mcp/http-server.php`（dead code）或 `bin/run-acceptance-tests.sh`（broken 但保留，避免擴大 diff；於 Unit 6 文件中標註「非 canonical，請用新 orchestrator」）
- **不做**：修 README line 39 的 `php mcp/http-server.php` 錯誤說明（文件漂移不在本輪 scope，記入 defect list）
- **不做**：接 Claude Desktop / Cursor、MCP spec 對齊、新增 CI、寫 PHPUnit 測試
- **不做**：schema 對齊本人真實 CMS、audit log、unpublish/archive tool

## Context & Research

### Relevant Code and Patterns

- **DI + config**：`src/Container.php` + `src/bootstrap.php`（callable factory，lazy singleton）；`config/mcp.php` 透過 `getenv()` 讀取所有環境變數（無 .env loader，env var 必須先 export）
- **Service 回應封裝**：所有 Service 方法回傳 `['ok' => bool, ...]`，失敗時 throw `RuntimeException`；`src/Mcp/WebsiteOpsTools.php` catch 並包成 `['ok' => false, 'error' => ...]`
- **MCP 分層**：`src/Mcp/McpServer.php` 純 request→response；`mcp/stdio-server.php` 與 `mcp/handler.php` 是 thin adapter
- **PSR-4**：`App\ → src/`（`composer.json`）
- **Migration runner**：`database/migrate.php` glob `database/migrations/*.sql`、依 `;` split、逐句 `PDO::exec`。Idempotent 由 SQL 的 `CREATE TABLE IF NOT EXISTS` 保證
- **路由**：`bin/router.php` 靜態檔案優先、否則 `require_once mcp/handler.php`；`mcp/handler.php` Bearer auth 實際有做（line 34~49），但 criterion 2 不測它

### Institutional Learnings

來自 `.ai-memory/feedback_mcp_development.md`（repo 內部記憶）：
- **兩段式測試策略**：no-DB smoke 先，DB-backed acceptance 後 — 與 brainstorm 流程一致
- **最小 seed 就夠**：1 lib / 3 tags / 1 cat / 3 articles 涵蓋所有 12 criteria → 本計畫選「freeze seed」而非「擴充 seed」
- **STDIO 模式不要印 STDOUT**：任何 log 必走 `fwrite(STDERR, ...)`，否則 Claude Desktop handshake 會壞（本輪 R11 不接真 client，但 R7 stdio roundtrip 需守這條）

### External References

本輪 skip。Tech stack（PHP 8.1 + MySQL 8 + Docker）有充分 local + institutional pattern。

### Reverse-engineered: 12 Criteria 清單（Unit 4/7 依賴）

| # | 檢查 | DB? | Seed 依賴 | Silent-pass 風險 |
|---|------|-----|-----------|------------------|
| 1 | `count(Tools)==10`, Resources==5, Prompts==3（in-process，**不實際 call stdio-server.php**） | 否 | — | 低 |
| 2 | `MCP_API_KEY` 非空 + 非預設值（**不做 HTTP round-trip**） | 否 | `MCP_API_KEY` env | **高** — 不驗證 auth 真的有用 |
| 3 | `createDraft('test-article-'.time())` → `status=draft` | 是 | — | 低 |
| 4 | 取第一個 draft → `publishArticle` → `status=published` + `published_at NOT NULL` | 是 | 需 ≥1 draft（seed article id=1） | 低 |
| 5 | `getArticleSnapshot(2)` ok=true + `result.article` 存在（**hardcoded id=2**） | 是 | seed article id=2 是「Complete Article with SEO」 | **中** — 只檢查存在，沒驗 category_name/tags |
| 6 | `getCategorySnapshotBySlug('technology')` ok=true + `result.category` 存在 | 是 | seed category slug=technology | 低 |
| 7 | `listLibraries` + `searchTags('AI')` count>0 | 是 | seed tag name="Artificial Intelligence" slug="ai" | 低 |
| 8 | 取第一個 published → `assignArticleTags($id, [1,2])` → count==2 | 是 | **hardcoded tag IDs 1, 2**（seed AI=1, SEO=2） | 低 |
| 9 | `upsertCategorySeo(1, [...])` → `category_seo.meta_title == 'Technology Hub'` | 是 | hardcoded category_id=1 | 低 |
| 10 | `contentHealthSummary()` ok=true + `is_int(health_score)` | 是 | 任意 | **高** — int=100 也 pass |
| 11 | File exists: `config/nginx.conf.example` / `supervisor.conf.example` / `DEPLOYMENT.md` | 否 | — | 中 — 檔案存在但品質不檢查 |
| 12 | File exists: `README.md` / `TESTING.md` / `ACCEPTANCE.md` + README 含 `'Quick Start'` 字串 | 否 | — | 中 — 同上 |

## Key Technical Decisions

- **Freeze seed contract**（origin R5 (b) 選項）：institutional learning + 硬證據（每個 hardcoded id 都對得上）都指向不擴充；R5 改為描述「現行 seed 產生 1 lib / 3 tags / 1 cat / 3 articles 恰好支撐 12 criteria 的 assertion」。取消「≥2 分類 / 5 文章 / 3 tag library / 10 tags」表述。
- **鎖定 HTTP 路徑為 `bin/start-http-server.php` → `bin/router.php` → `mcp/handler.php`**；明確把 `mcp/http-server.php` 當 dead code 處理，但不刪除（不擴大 diff）。R8 的 curl endpoint 為 `POST /mcp/tools/call` 與 `POST /mcp/resources/read`（body shape 見 Unit 5）
- **Criterion 1 不改本體、另補 stdio roundtrip 腳本**（`bin/test-stdio-roundtrip.php`）真正 spawn stdio-server.php 子進程並 JSON-RPC 互動：避免動 `bin/test-acceptance-criteria.php` 的既有 12 項編號、又補上 R7 驗證洞
- **Criterion 2 不改本體、另補 HTTP 401 負向腳本**（合併進 Unit 5 curl smoke）：同樣理由 — 保持 12 編號穩定，用補充腳本彌補缺失 assertion
- **期望值 vs 實際值的輸出方式**：直接 in-place 修改 `bin/test-acceptance-criteria.php`，每個 criterion 區塊用 `echo 'Expected: X'` / `echo 'Actual: Y'` 前置 pass/fail 判定（不改 assertion 邏輯）
- **Orchestrator 用 bash script（`bin/acceptance.sh`）**，非 Makefile / PowerShell：既有 `bin/run-acceptance-tests.sh` 用 bash，與之一致；Windows 使用者需 Git Bash or WSL（brainstorm 假設成立）
- **Manual spot-check 選 C3 / C5 / C8 / C10**：origin R6 指定前三個，C10 基於 silent-pass 風險由本計畫追加
- **McpServer.php catch 遺漏 `use Exception;` 預修（Unit 0）**：Research 查證為 **4 個 catch site（line 54 / 132 / 181 / 237）**，全部可用 line 5 加一行 `use Exception;` 解決。Happy path acceptance 幾乎不會觸發 catch（PDOException 走 RuntimeException 而 RuntimeException 已 import），因此「讓 acceptance 找這個 bug」是空頭支票。承認這是靜態檢查可見的問題，先修再驗收，不偽裝 runtime discovery
- **`docker-compose.yml` 不含 Adminer/phpMyAdmin**（origin deferred question）：純 MySQL service 即可；除錯用 `docker compose exec mysql mysql -u...` 足夠，不增外部 port 與映像
- **Docker 失敗時 fallback 決策**：本機原生 MySQL + port 33066（同時在 `.env` DSN 加 `port=33066`），不改用 SQLite；Unit 6 orchestrator 於 `docker compose up` 失敗時印 fallback guidance，指向此決策
- **`docker-compose.yml` 密碼必須用 `${VAR}` 插值**：所有 `MYSQL_*_PASSWORD` 欄位以 `${MYSQL_ROOT_PASSWORD}` / `${MYSQL_PASSWORD}` 形式指向 `.env`（gitignored），**禁止** hardcode 字面值。docker-compose.yml 本身 commit 入 repo，絕不得內嵌 credential

## Open Questions

### Resolved During Planning

- **R5 擴充 vs 凍結**：凍結（institutional learning + hardcoded id 吻合）
- **R8 活躍 HTTP 路徑**：`bin/start-http-server.php` → `bin/router.php` → `mcp/handler.php`；tool call 走 `POST /mcp/tools/call` + `{"name": ..., "arguments": {...}}`
- **Bearer auth 是否真的有做**：有做（`mcp/handler.php:34-49`），但 criterion 2 沒測 round-trip — 用 Unit 5 的負向 curl 補
- **docker-compose 是否要 Adminer**：不要，純 MySQL
- **criterion 11/12 doc-shaped 失敗分類**：檔案都存在，目前 pass；若 planning 後發現缺檔，視為 non-blocking（只記錄，不修，不在本輪 scope）

### Deferred to Implementation

- Docker fallback 步驟的實際命令（port 33066、native MySQL 路徑）→ 執行時若 Docker 起不來才寫，寫在 acceptance-results.md 的 environment 欄位
- 12 criteria 跑完後、curl smoke 前是否要 re-seed：**預設順序 = 先 curl smoke（唯讀）再 acceptance**；若改為先 acceptance 則 curl 會看到 mutation 後狀態。Unit 5 固定「curl smoke 在 acceptance 之前」，避免跨測試污染
- `composer install` 在 Windows 11 + PHP 8.1 若遇 platform check 衝突的 workaround → 執行時若遇到才處理
- `bin/acceptance.sh` re-run 契約：**一次完整跑到底才可信**；中斷後的 partial re-run 必須 `php bin/seed-test-data.php` 重置，否則狀態髒、evidence 不可比對

## High-Level Technical Design

> *以下為方向性指引，非實作規範。實作者可依實際 code 細節調整。*

### Pipeline 執行序列

```mermaid
sequenceDiagram
    participant U as User (bin/acceptance.sh)
    participant C as composer
    participant D as Docker
    participant M as MySQL
    participant P as PHP Scripts
    participant H as mcp/handler.php
    participant R as Report

    U->>C: composer install
    U->>D: docker compose up -d
    D->>M: start + healthcheck
    U->>D: wait for healthy (mysqladmin ping)
    U->>P: php database/migrate.php
    P->>M: CREATE TABLE IF NOT EXISTS x8
    U->>P: php database/migrate.php (二次)
    P->>M: 無變動
    U->>P: snapshot information_schema diff
    U->>P: php bin/seed-test-data.php
    P->>M: TRUNCATE + INSERT
    U->>P: php bin/test-mcp.php (no-DB smoke)
    U->>P: php bin/test-stdio-roundtrip.php (R7 補洞)
    U->>P: php bin/test-acceptance-criteria.php (12 criteria, Expected vs Actual)
    U->>H: curl smoke (bin/acceptance-curl-smoke.sh)
    Note over U,H: 401 negative → tools/list → tools/call → resources/read
    U->>R: 生成 acceptance-results.md 範本 + manual spot-check protocol
```

### HTTP 端點對照（R8/R11 curl target）

| Path | Body | 用途 |
|------|------|------|
| `POST /mcp/tools/list` | — | 列 10 tools（正向） |
| `POST /mcp/tools/list`（**無 Bearer**） | — | 預期 401（負向，補 criterion 2 缺口） |
| `POST /mcp/tools/call` | `{"name":"find_articles_missing_seo","arguments":{}}` | 唯讀 tool（R11） |
| `POST /mcp/resources/read` | `{"uri":"ops://dashboard/content-health"}` | 唯讀 resource（R11） |

## Implementation Units

- [ ] **Unit 0: McpServer catch import 預修**

**Goal:** 在 acceptance 開跑前修掉靜態可見的 `catch (Exception $e)` 未 import `\Exception` bug，避免 acceptance 變成尋找已知問題的 theatre。

**Requirements:** 無直接 R 對應；為 R6/R7/R8 路徑上的 implicit 穩定性前置

**Dependencies:** 無

**Files:**
- Modify: `src/Mcp/McpServer.php` — 於 line 5（namespace imports 區）加一行 `use Exception;`
- Test: 無獨立 test 檔；Unit 4 的 stdio roundtrip 與 Unit 5 的 curl smoke 自然覆蓋

**Approach:**
- 單點修改：namespace imports 區加 `use Exception;`
- **不動** 任何 catch 區塊邏輯、不動其他 import（`use RuntimeException;` 保留）
- 驗證：`grep -n "^use " src/Mcp/McpServer.php` 應看到兩行 `use Exception;` 與 `use RuntimeException;`
- Optionally 跑 `php -l src/Mcp/McpServer.php` 確認無 syntax error

**Patterns to follow:**
- 既有 `use RuntimeException;` 的 namespace import 風格

**Test scenarios:**
- *Happy path:* 修改後 `php -l` 通過；`php bin/test-mcp.php`（Unit 6 step 9）仍正常回報 10/5/3
- *Edge case:* 若後續 Service 拋出非 RuntimeException 的 \Exception 子類，catch 塊能正常接住並回 JSON-RPC error（原本此路徑 fatal）

**Verification:**
- Diff 限於 1 行新增
- `bin/test-mcp.php` 不 regression

---

- [ ] **Unit 1: Docker + 環境設定**

**Goal:** 建立可重現的 MySQL 8 容器環境、對齊 `.env.example` 與 composer 前置條件，讓後續所有 `php ...` 指令有穩定起跑點。

**Requirements:** R0, R1, R2

**Dependencies:** 無（這是第一個 unit）

**Files:**
- Create: `docker-compose.yml`
- Modify: `.env.example`
- Test: 無（基礎設施 unit；驗證由 Unit 2 的 migrate 接手）

**Approach:**
- `docker-compose.yml`：單一 `mysql:8.0` service，port `3306:3306`
  - env vars：`MYSQL_ROOT_PASSWORD: ${MYSQL_ROOT_PASSWORD}`、`MYSQL_DATABASE: website_ops`（避免內嵌 credential）
  - **不建 `MYSQL_USER` / `MYSQL_PASSWORD`**（簡化：acceptance 直接用 root，與現況 `.env.example` 的 `DB_USER=root` 對齊，避免 MYSQL_USER 無 DROP 權限導致 `bin/seed-test-data.php` TRUNCATE 失敗）
  - `healthcheck`: `mysqladmin ping -h localhost -uroot -p$MYSQL_ROOT_PASSWORD`，`interval: 5s`, `retries: 20`, `start_period: 30s`（Windows 首次 init 40s+ 有緩衝，**總 wait 上限 120s**）
  - Volume：`./docker/mysql-data:/var/lib/mysql` 供 dev；需加入 `.gitignore`
- `.env.example`：
  - DSN dbname 從 `yourdb` 改成 `website_ops`
  - 保留 `DB_USER=root`、`DB_PASS=<同步 MYSQL_ROOT_PASSWORD>`
  - **新增 `MYSQL_ROOT_PASSWORD=<請自行設定>` 一行**（docker-compose `${VAR}` 會讀取；與 `DB_PASS` 同值）
  - **新增 `MCP_API_KEY` 生成指引註解**：`# Generate strong key: openssl rand -hex 32`
  - 加註解「本機原生 MySQL fallback 時：port=33066 + 同步修改 DSN 的 `port=` 片段」
- **不動** `config/mcp.php`（既有 `getenv()` 讀取邏輯就位）
- Port 衝突 fallback：`docker-compose.yml` 加註解「3306 衝突時改用 33066:3306 並同步 `.env` DSN 加 `port=33066`」
- `.gitignore` 確認包含 `docker/mysql-data/` 與 `docs/acceptance-evidence/*.log`（Unit 5 evidence 防 token 洩漏）

**Patterns to follow:**
- 既有 `config/mcp.php` 已用 `getenv()` 讀取，不需新 loader
- PHP 8 / MySQL 8 官方 image + healthcheck 是標準做法

**Test scenarios:**
- *Test expectation: none* — 基礎設施 unit，無 code behavior 可測。驗證 = Unit 2 能連上並跑 migrate。

**Verification:**
- `docker compose up -d` 成功，`docker compose ps` 顯示 MySQL service `healthy`
- `.env`（由使用者從 `.env.example` 複製）DSN 能成功建立 PDO 連線（`php -r 'new PDO(getenv("DB_DSN"), ...)'`）
- `composer install` 完成，`vendor/autoload.php` 存在
- `php -v` 回報 ≥ 8.1

---

- [ ] **Unit 2: Migration Idempotency 驗證**

**Goal:** 確認 `database/migrate.php` 在全新 MySQL 上連跑兩次不會錯、且 schema 完全收斂（非只檢查 exit code）。

**Requirements:** R3

**Dependencies:** Unit 1

**Files:**
- Modify（可選）: `database/migrate.php` — 若現有實作無 error 足以證明 idempotent，不動；否則只補 log 輸出
- Test: 無獨立 test 檔，驗證透過 snapshot diff（在 Unit 6 orchestrator 中以 mysql CLI 一行完成）

**Approach:**
- **不另寫 PHP 腳本**（避免新檔案冗餘；mysql CLI 足夠）
- Unit 6 orchestrator 用一行 mysql 查詢存兩次 snapshot 再 diff：
  ```
  mysql -h 127.0.0.1 -uroot -p$DB_PASS website_ops \
    -e "SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='website_ops' UNION ALL SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME,NON_UNIQUE,'' FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='website_ops' ORDER BY 1,2,3" \
    > /tmp/schema-{a,b}.txt
  ```
- 預期結果：`diff /tmp/schema-a.txt /tmp/schema-b.txt` 輸出為空（R3 evidence）；8 張表齊全
- **R3 evidence 不得被 skip**：Unit 6 step 5/7 若此 diff 非空即 hard fail（不提供「由人工 spot-check」逃生口）

**Patterns to follow:**
- 既有 `database/migrate.php` 的 PDO 使用風格

**Test scenarios:**
- *Happy path:* 第一次跑 migrate 後，8 張表存在；第二次跑後，snapshot A==B
- *Edge case:* 若某張表已手動增加欄位（simulate drift），第二次 migrate 不應 drop 那個欄位（IF NOT EXISTS 本來就不會）；此情境為 spot-check，不必自動化

**Verification:**
- `bin/check-schema-snapshot.php`（或等效 bash）輸出 A/B 兩份 JSON，`diff` 結果為空（single line 或無 output）
- `SHOW TABLES` 顯示 8 張表

---

- [ ] **Unit 3: Seed Contract 凍結 + 文件化**

**Goal:** 把 origin R5 的「≥2 分類 / 5 文章 / 3 tag library / 10 tags」調整成與 `bin/seed-test-data.php` 實際行為對齊的描述，並文件化 seed contract 作為未來 criteria 改動的 reference。

**Requirements:** R5

**Dependencies:** Unit 1（需能連 DB 驗證）

**Files:**
- Modify: `docs/brainstorms/2026-04-23-acceptance-validation-requirements.md`（R5 文字 + Key Decisions）
- Modify: `bin/seed-test-data.php` — **不動資料**，僅在檔頭加 comment 標註「SEED CONTRACT (frozen 2026-04-23)：1 tag_library / 3 tags / 1 category / 3 articles，AUTO_INCREMENT 依賴見 `docs/plans/2026-04-23-001-*-plan.md`」
- Test: 無（資料不動，無行為改變）

**Approach:**
- 更新 R5 為：「`bin/seed-test-data.php` 產生 frozen contract：1 tag_library、3 tags（AI=id1, SEO=id2, Marketing=id3）、1 category（slug=technology, id=1）、3 articles（id=1 draft, id=2 published with SEO, id=3 published no SEO）、2 article_tags (article 2 ↔ tags 1,2)。此 contract 為 12 criteria 的 hardcoded id 依賴，變更需同步更新 `bin/test-acceptance-criteria.php`」
- `bin/seed-test-data.php` 檔頭加 3 行 comment，說明 contract 凍結原因與 planning 文件連結

**Patterns to follow:**
- 既有 seed script 的 TRUNCATE-then-INSERT 順序

**Test scenarios:**
- *Test expectation: none* — 純文件化 unit，資料產物不變

**Verification:**
- R5 文字更新後與 seed 腳本 diff 對照一致
- `bin/seed-test-data.php` 檔頭 comment 存在

---

- [ ] **Unit 4: Test Harness 儀表化（Expected vs Actual + STDIO 補洞）**

**Goal:** 讓 `bin/test-acceptance-criteria.php` 每個 criterion 印「期望值：X / 實際值：Y」避免 silent-pass，並補上 `bin/test-stdio-roundtrip.php` 真實 exercise stdio-server.php（criterion 1 的洞）。

**Requirements:** R6, R7

**Dependencies:** Unit 1（需 DB），Unit 3（seed contract 鎖定）

**Files:**
- Modify: `bin/test-acceptance-criteria.php`（加 expected/actual echo，**不改 assertion 邏輯、不改 criterion 編號**）
- Create: `bin/test-stdio-roundtrip.php`（新 smoke 腳本）
- Test: 無獨立 test 檔，這兩個腳本本身即是驗收工具

**Approach:**

*`test-acceptance-criteria.php` 改動*：
- 每個 criterion 區塊（目前大致是 `echo "\n=== Criterion N: ..."` + service call + 斷言）前後補兩行 echo：
  - `echo "  Expected: <人類可讀期望描述>\n"`（例：「article id=2 的 snapshot，ok=true，result.article 為關聯陣列」）
  - `echo "  Actual: <實際值 JSON-encoded>\n"`（例：`echo "  Actual: " . json_encode($result, JSON_UNESCAPED_UNICODE)`）
- **不動** assertion 條件、criterion 編號、整體流程；diff 應限於每個 criterion ~2–3 行 echo

*`test-stdio-roundtrip.php` 新增*：
- `proc_open('php ' . __DIR__ . '/../mcp/stdio-server.php', ...)` 起子進程
- 透過 stdin 寫入三個 JSON-RPC 請求：`initialize`、`tools/list`、`resources/list`（line-delimited）
- 從 stdout 讀回應，parse JSON，驗證 `result.tools` 長度 ==10、`result.resources` 長度 ==5
- **STDERR 完全分離**：stderr log 不解析、不 assert，僅印到主控台供人看
- 每步 Expected/Actual echo 與 acceptance harness 一致

**Execution note:** Unit 4 不需 test-first — 它本身是 test harness，不是 feature code。實作時 reference 既有 `bin/test-mcp.php` 的 in-process smoke 風格即可。

**Technical design:**
*`test-stdio-roundtrip.php` 結構（方向性）*：
```
open child proc (stdio-server.php)
for each request in [initialize, tools/list, resources/list]:
  write request JSON + "\n" to child stdin
  read one line from child stdout
  parse JSON, echo Expected/Actual
  assert expected shape
close child proc
exit 0 if all pass else 1
```
*此為方向性說明，非實作規範。細節（timeout、proc_close 訊號）由實作者處理。*

**Patterns to follow:**
- `bin/test-mcp.php` 的 in-process check 風格（Expected/Actual echo 可抄同樣格式）
- `mcp/stdio-server.php` 的 `fgets(STDIN)` 主迴圈（client 端以相反方向模擬）
- `.ai-memory/feedback_mcp_development.md`：STDIO 模式不要在 STDOUT 印任何非 protocol 內容

**Test scenarios:**
- *Happy path（acceptance harness 改動）：* 每個 criterion 都額外印出 Expected 與 Actual 兩行；原有 pass/fail 判定不變
- *Happy path（stdio roundtrip）：* child proc 啟動成功、三個 JSON-RPC 請求都有 valid response、tools 長度 == 10、resources 長度 == 5
- *Error path（stdio roundtrip）：* child proc 啟動失敗（e.g., autoload 缺）→ stderr 印出錯誤 + exit code != 0，不吃掉錯誤
- *Integration：* `bin/acceptance.sh`（Unit 6）能成功序列執行兩個腳本，輸出能被人眼辨識 Expected/Actual 對照

**Verification:**
- `php bin/test-acceptance-criteria.php` 輸出每個 criterion 都有 `Expected:` / `Actual:` 兩行
- `php bin/test-stdio-roundtrip.php` 成功啟動 stdio server、回報 3 個請求結果，exit 0
- 人類閱讀 output 能在 30 秒內判斷哪個 criterion 實際在做什麼（silent-pass risk 降低）

---

- [ ] **Unit 5: HTTP Curl Smoke（R8 + R11 + 401 負向）**

**Goal:** 建立一個 bash 腳本，真實 HTTP round-trip 驗證 Bearer auth + 唯讀 tool + 唯讀 resource，補上 criterion 2 的 config-only 缺口與 origin R11 的 end-to-end evidence。

**Requirements:** R8, R11

**Dependencies:** Unit 1（.env + MCP_API_KEY）, Unit 2（migrate 完成才能有 schema），Unit 3（seed 讓 tool 回應不為空）

**Files:**
- Create: `bin/acceptance-curl-smoke.sh`
- Create: `docs/acceptance-evidence/`（目錄）— 存放 curl 的 request/response log 作為 R9 evidence
- Test: 無獨立 test 檔，本 unit 即是 smoke harness

**Approach:**
- 腳本啟動前：預期 HTTP server 已由 `bin/acceptance.sh`（Unit 6）於背景啟動並**已完成 env var export**（`MCP_API_KEY` 等必為 exported，而非僅 `.env` 內的未 export 值）
- 固定端點：`http://127.0.0.1:${MCP_PORT:-8080}${MCP_PATH_PREFIX:-/mcp}`
- 四個測試步驟，逐個 `curl -s -w "\nHTTP:%{http_code}\n"` 並**以 sed 過濾 Authorization header**後 tee 到 `docs/acceptance-evidence/curl-<step>.log`：
  - 過濾 pipeline：`curl ... 2>&1 | sed 's/Bearer [A-Za-z0-9_-]\+/Bearer [REDACTED]/g' | tee docs/acceptance-evidence/curl-<step>.log`
  - **禁用 `curl -v`**（避免完整 request header 外洩）
  - `.gitignore` 已在 Unit 1 加 `docs/acceptance-evidence/*.log`，兩道防線
- 四步驟：
  1. **401 負向**：`POST /mcp/tools/list` 不帶 `Authorization` header → 預期 HTTP 401 + JSON `{"error":"Unauthorized"}`
  2. **tools/list 正向**：`POST /mcp/tools/list` 帶 `Authorization: Bearer $MCP_API_KEY` → 預期 HTTP 200 + `result.tools` 長度 == 10
  3. **tool call（唯讀）**：`POST /mcp/tools/call` body `{"name":"find_articles_missing_seo","arguments":{}}` → 預期 HTTP 200 + `result.content[0].text` 可 JSON-decode 為 `{ok:true,...}`
  4. **resource read**：`POST /mcp/resources/read` body `{"uri":"ops://dashboard/content-health"}` → 預期 HTTP 200 + `result.contents[0].text` 可 JSON-decode

**Execution note:** 執行順序務必在 `bin/test-acceptance-criteria.php` **之前**（curl smoke 純唯讀，不污染 state；acceptance harness 會 mutation `category_seo` 影響 content-health 數字）。若必須反序，需在 harness 後重新 re-seed 才跑 curl — 本計畫默認不走反序。

**Technical design:**
*腳本流程（方向性）*：
```
read MCP_API_KEY, MCP_PORT, MCP_PATH_PREFIX from .env
BASE="http://127.0.0.1:$PORT$PREFIX"
for step in (401-neg, tools-list, tools-call, resources-read):
  curl ... | tee docs/acceptance-evidence/curl-$step.log
  parse http_code + jq check
  echo "Expected: ... / Actual: ..."
  set fail flag if mismatch
exit 1 if any fail
```
*此為方向性指引，jq 可用簡單 grep 替代。*

**Patterns to follow:**
- 既有 `bin/run-acceptance-tests.sh` 的 bash 風格（但不重用其邏輯，它本身是 broken 的 canonical 替換對象）
- `mcp/handler.php:34-49` 的 auth 行為（用它來對照 401 負向預期）

**Test scenarios:**
- *Happy path（tools/list 正向）：* 帶 bearer → 200 + tools count 10
- *Error path（401 負向）：* 不帶 bearer → 401，JSON body 含 "Unauthorized"
- *Happy path（tool call）：* `find_articles_missing_seo` → 200 + `ok:true`（seed 狀態下應有 1 篇 id=3 "Published but No SEO"）
- *Happy path（resource read）：* `ops://dashboard/content-health` → 200 + 含 `health_score` 的 JSON
- *Edge case：* 若 HTTP server 沒起來 → curl connection refused → 腳本提前失敗、非 false green

**Verification:**
- 4 步驟全 pass，exit 0
- `docs/acceptance-evidence/curl-*.log` 4 份檔案存在，內容可讀
- 401 負向那步真的回 401（不是 200 + 錯誤 body；這是 criterion 2 的真正補強）

---

- [ ] **Unit 6: Acceptance Orchestrator（`bin/acceptance.sh`）**

**Goal:** 一鍵從乾淨 repo 跑到 acceptance 全綠（或明確失敗），取代 broken 的 `bin/run-acceptance-tests.sh`。

**Requirements:** Success Criteria 第 2 條（一份 ≤8 步 sequence 或 `bin/acceptance.sh` 收斂）

**Dependencies:** Unit 0 ~ Unit 5

**Files:**
- Create: `bin/acceptance.sh`
- Modify: `bin/run-acceptance-tests.sh` — **僅在檔頭加 comment 標註「Deprecated — use bin/acceptance.sh; this script only partially covers 4/12 criteria」**，不刪（不擴大 diff）
- Test: 無獨立 test 檔

**Approach:**

步驟序（每步失敗即 exit non-zero 並印當前階段名）：

**Pre-flight（必跑、任何失敗 hard fail）**：
1. 驗證 bash 環境：`[[ -n "$BASH_VERSION" ]] || { echo 'Run under bash (Git Bash / WSL), not cmd/PowerShell'; exit 1; }`
2. 驗證 `vendor/autoload.php` 存在（若缺，提示執行 `composer install` 後退出）
3. 驗證 `.env` 存在（若缺，提示 `cp .env.example .env` 後退出）
4. **Load + export env**：`set -a; source .env; set +a` 確保 `MCP_API_KEY` / `DB_*` / `MYSQL_ROOT_PASSWORD` 對背景 PHP 子進程可見
5. **Strong-key gate**：`grep -q 'replace-with-strong-secret\|^MCP_API_KEY=$\|^MCP_API_KEY=test' .env && { echo 'MCP_API_KEY 是弱值或預設值，請用 openssl rand -hex 32 重設'; exit 1; }` + `[[ ${#MCP_API_KEY} -ge 32 ]] || { echo 'MCP_API_KEY 長度 < 32，請重設'; exit 1; }`（把 user-setup error 與 code defect 隔開）
6. `php -v` 確認 ≥ 8.1

**DB 環境**：
7. `docker compose up -d` + 迴圈等 `docker compose ps` 顯示 `healthy`（max 120s；若 timeout 印 fallback guidance：「改本機原生 MySQL + port 33066 + 同步 .env DSN」）
8. `php database/migrate.php`
9. Snapshot A：`mysql ... > /tmp/schema-a.txt`（見 Unit 2 Approach 的 mysql 查詢）
10. `php database/migrate.php`（二次）
11. Snapshot B + diff：`mysql ... > /tmp/schema-b.txt && diff /tmp/schema-a.txt /tmp/schema-b.txt` — **不可空**，若 diff 非空 hard fail
12. `php bin/seed-test-data.php`

**Smoke + HTTP**：
13. `php bin/test-mcp.php`
14. `php bin/test-stdio-roundtrip.php`
15. Start HTTP server（不走 `start-http-server.php` wrapper，避免 Windows passthru 訊號問題）：`php -S 127.0.0.1:${MCP_PORT:-8080} -t . bin/router.php > /tmp/http-server.log 2>&1 & HTTP_PID=$!`
16. Wait for port open（`until nc -z 127.0.0.1 ${MCP_PORT:-8080}; do sleep 0.5; done`，max 10s）
17. **Bind verification**：`netstat -ano | grep "127.0.0.1:${MCP_PORT:-8080}" || { echo 'HTTP server 未綁在 127.0.0.1'; exit 1; }`（S3 防誤綁 0.0.0.0）
18. `bash bin/acceptance-curl-smoke.sh`

**Harness + Cleanup**：
19. `php bin/test-acceptance-criteria.php`
20. Cleanup：`trap` 處理（見下）
21. Echo「All acceptance steps completed. See `docs/acceptance-evidence/` and run manual spot-check per `docs/plans/2026-04-23-001-*-plan.md` Unit 7.」

使用者只打一個命令 `bash bin/acceptance.sh`，Success Criteria「≤8 步或收斂為 orchestrator」由後者滿足。

**Execution note:**
- Script 開頭：`set -euo pipefail`
- Cleanup trap（含 Windows 友善 kill tree）：
  ```
  cleanup() {
    if [[ -n "${HTTP_PID:-}" ]]; then
      if command -v taskkill &>/dev/null; then
        taskkill //F //T //PID "$HTTP_PID" 2>/dev/null || true
      else
        kill -- -"$HTTP_PID" 2>/dev/null || kill "$HTTP_PID" 2>/dev/null || true
      fi
    fi
    docker compose down 2>/dev/null || true
  }
  trap cleanup EXIT
  ```

**Patterns to follow:**
- 既有 `bin/run-acceptance-tests.sh` 的 bash 風格（但不重用邏輯）
- 標準 Docker Compose healthcheck wait loop（`while ! docker compose ps | grep healthy; do sleep 2; done`）

**Test scenarios:**
- *Happy path：* 全新 repo + Docker Desktop 正常 → `bash bin/acceptance.sh` 跑完、exit 0、`docs/acceptance-evidence/` 有 4 份 log
- *Error path（vendor 缺）：* 不先 composer install → step 1 失敗，印 guidance
- *Error path（Docker 無法起）：* `docker compose up` 失敗 → exit non-zero，fallback guidance 指向 brainstorm 的「native MySQL + port 33066」路徑
- *Edge case（MySQL 慢啟動）：* healthcheck wait loop 達 60s 上限仍未 healthy → 明確 fail、不假裝成功
- *Integration：* 背景 HTTP server 被正確 kill（trap），避免留 process 卡 port

**Verification:**
- `bash bin/acceptance.sh` 在 healthy env 下 exit 0
- 任何 step 失敗時，stderr 印出當前 step 名稱，使用者能定位
- `bin/run-acceptance-tests.sh` 檔頭 comment 警告已加上

---

- [ ] **Unit 7: Acceptance Results 報告 + Manual Spot-check Protocol**

**Goal:** 提供 `docs/brainstorms/2026-04-23-acceptance-results.md` 範本（含 12 criteria 表格 + defect list + 下輪工作清單 section），並書面化 manual spot-check 協定（C3, C5, C8, C10）。

**Requirements:** R9, R10, Success Criteria 第 4 條

**Dependencies:** Unit 6 執行結果（真正填入的值由 acceptance 執行時寫入，非本 unit 預先填）

**Files:**
- Create: `docs/brainstorms/2026-04-23-acceptance-results.md`（範本，含 TODO 標記待 acceptance 執行填入）
- Test: 無獨立 test 檔，驗證 = 執行 acceptance 時能依範本逐格填入

**Approach:**

範本結構（簡化版，細節由執行時填入）：
```
# Acceptance Results - 2026-04-23

## Environment
- OS / Docker / PHP / MySQL versions (填)
- Fallback used? (yes/no, 說明)

## Pre-flight
- [ ] composer install passed
- [ ] docker healthcheck passed
- [ ] migrate idempotent (schema diff = empty)

## 12 Criteria Results

| # | Expected | Actual | Pass/Fail | Evidence | Note |
|---|----------|--------|-----------|----------|------|
| 1 | ... | ... | ... | stdout line | |
| ...
| 12 | ... | ... | ... | ... | |

## Manual Spot-check Results
- **C3 assertion vs DB reality**: (填)
- **C5 assertion vs DB reality**: (填)
- **C8 assertion vs DB reality**: (填)
- **C10 silent-pass audit**: health_score 數值合理性人工判斷（填）

## HTTP Curl Smoke (Unit 5)
- [ ] 401 negative → 401 returned
- [ ] tools/list → 200 + 10 tools
- [ ] tools/call find_articles_missing_seo → 200 + ok:true
- [ ] resources/read ops://dashboard/content-health → 200 + health_score

Evidence files: docs/acceptance-evidence/curl-*.log

## Defect List
| ID | Severity | Description | Blocking? | Localised? | Action |
|----|----------|-------------|-----------|------------|--------|
| D1 | P0 / P0' / non-blocking | ... | ... | ... | fix now / defer | |

（預計 D1 候選：`src/Mcp/McpServer.php:54` catch Exception 遺漏 import — 若 acceptance 觸發，屬 P0 blocking-and-localised 當場修）

## Next Round: Work Items for 真實 CMS 接線（Success Criteria #4 必填）
1. Schema diff：本 repo 8 張表 vs 本人實際 CMS 的 table 結構
2. MCP protocol version 對齊：確認 `src/Mcp/McpServer.php` 的 `"2024-11-05"` 與 Claude Desktop / Cursor 期望版本相容
3. STDIO 模式 STDOUT 清潔性驗證（institutional learning 提醒：污染 STDOUT 會壞 Claude Desktop handshake）
4. Audit log table 設計
5. Unpublish / archive tool 設計
6. README line 39 修正（`php mcp/http-server.php` → 改為文件化 dead code）
7. `bin/run-acceptance-tests.sh` 處置（刪除 or 合併進 `bin/acceptance.sh`）
```

**Manual spot-check 協定**（寫在 plan 裡或 results.md 的附錄）：
- **C3**：跑完後手動 `SELECT * FROM articles WHERE slug LIKE 'test-article-%' ORDER BY id DESC LIMIT 1;` 確認最新一筆 status='draft' 且 title='Test Article'
- **C5**：`SELECT * FROM articles WHERE id=2;` 確認 return 的 `category_name` 對應 `categories.id=1.name` = 'Technology'，tags 陣列包含 AI + SEO
- **C8**：`SELECT tag_id FROM article_tags WHERE article_id=<picked_published_id> ORDER BY tag_id;` 確認結果為 `[1, 2]` 恰好
- **C10**：檢視 harness print 的 `health_score` 數值，對照「2 篇 published（1 有 SEO、1 無）+ 1 category 無 SEO」人工估算合理區間（例如 20~60%），若回傳 100 或 0 視為 silent-pass defect

**Patterns to follow:**
- 既有 `docs/brainstorms/2026-04-23-acceptance-validation-requirements.md` 的 markdown 風格

**Test scenarios:**
- *Test expectation: none* — 文件模板 unit。驗證 = 執行 acceptance 時能依範本逐格填入。

**Verification:**
- 範本檔存在，每個 TODO 區塊標記清楚
- Success Criteria 第 4 條「下一輪工作清單」是 Required section，acceptance 結束若未填 → 報告不完成、不算通過

## System-Wide Impact

- **Interaction graph**：
  - 使用者 → `bin/acceptance.sh` → composer / docker / php scripts → MySQL + HTTP handler + stdio-server
  - 背景 HTTP server process 需被 trap 清理，否則留 port 卡住下輪
- **Error propagation**：
  - Unit 6 的 orchestrator 採 `set -euo pipefail` — 任一 step 失敗立即 exit 並印 step 名
  - Service 層既有錯誤走 `RuntimeException → Tool catch → ok:false` 封裝；本計畫不改變此契約
- **State lifecycle risks**：
  - Acceptance harness 會 mutation `category_seo`（C9）與 `article_tags`（C8）— **curl smoke 必須在 acceptance 之前跑**（Unit 5 Execution note）
  - `bin/seed-test-data.php` 是 TRUNCATE-then-INSERT；多次執行清乾淨，但會刪掉使用者手動插入的測試資料（dev 專用，不接 prod）
- **API surface parity**：
  - 本輪不改任何 MCP tool / resource / prompt signature
  - Unit 5 確認 HTTP endpoint 為 `/mcp/tools/call` 等；不改 handler.php 路由
- **Integration coverage**：
  - Unit 4 的 stdio roundtrip + Unit 5 的 curl smoke **首次**真實 cross-layer 驗證 stdio-server.php 與 handler.php，補 criterion 1/2 單元測試看不到的行為
- **Unchanged invariants**：
  - `src/Services/*.php`, `src/Mcp/Website*Tools.php`, `src/Mcp/McpServer.php`（除非觸發 line 54 defect），`database/migrations/*.sql`, `config/mcp.php` 全部不改
  - `bin/seed-test-data.php` 只加檔頭 comment，資料不動
  - `bin/test-acceptance-criteria.php` 只加 echo，criterion 編號、assertion 邏輯、流程不動
  - `composer.json`、`.gitignore`、既有 `bin/router.php` / `bin/start-http-server.php` / `mcp/stdio-server.php` / `mcp/handler.php` 不動

## Risks & Dependencies

| Risk | Mitigation |
|------|------------|
| Docker Desktop 在 Windows 11 起不來（WSL2 / 授權 / port 衝突） | Unit 1 `.env.example` 預留 fallback 註解；Unit 6 orchestrator 失敗訊息指向 Key Decisions 的 native MySQL + port 33066 路徑 |
| MySQL healthcheck wait loop 在慢啟動環境逾時 | docker-compose `start_period: 30s` + `retries: 20` + orchestrator total max 120s；失敗即清晰錯誤（非假裝成功） |
| 背景 HTTP server 未被 trap 清理（Windows 尤甚） | Unit 6 cleanup trap 含 `taskkill //F //T //PID` 處理 kill tree；不走 `start-http-server.php` wrapper，直接 `php -S` + `HTTP_PID=$!` |
| env var 沒 export 給背景 PHP 子進程 | Unit 6 pre-flight step 4 用 `set -a; source .env; set +a`；所有 `MCP_*` / `DB_*` export 後才啟 HTTP server |
| MCP_API_KEY 弱值通過 criterion 2 造成假綠 | Unit 6 strong-key gate（長度 ≥ 32 + 排除預設/常見弱值）在 pre-flight 即拒絕執行 |
| curl evidence 洩漏 Bearer token | Unit 5 sed 過濾 + 禁 `curl -v` + `.gitignore` `docs/acceptance-evidence/*.log` 雙防線 |
| Curl smoke 先後順序錯誤導致污染 | Unit 5/6 Execution note 固定「curl smoke → acceptance harness」順序 |
| Windows 11 上 bash 腳本相容性（Git Bash / WSL） | brainstorm Dependencies 已假設；若使用者用 cmd/PowerShell 需改包 `.ps1` — 記為下輪工作（不在本輪 scope） |
| `composer install` 在較新 PHP（8.3/8.4）跑 `^8.1` 專案時 platform check | Unit 1 Verification 明確驗 `php -v`；若衝突，執行時加 `composer install --ignore-platform-req=php` 或降 PHP；不預先決定 |

## Documentation / Operational Notes

- 本計畫**不**更新 README.md / ACCEPTANCE.md / TESTING.md（避免擴大 diff；記為下輪）
- Acceptance 結果進 `docs/brainstorms/2026-04-23-acceptance-results.md`（Unit 7 範本）
- Evidence log 進 `docs/acceptance-evidence/curl-*.log` + 可選 `schema-a.json` / `schema-b.json`
- 執行完後若所有 P0 修完但仍有 non-blocking defect，將其列入 results.md 的 defect list + "Next Round Work Items"

## Sources & References

- **Origin document**: [docs/brainstorms/2026-04-23-acceptance-validation-requirements.md](docs/brainstorms/2026-04-23-acceptance-validation-requirements.md)
- **Key files referenced**:
  - `src/Mcp/McpServer.php`（JSON-RPC router；line 54 latent bug）
  - `src/Container.php` + `src/bootstrap.php`
  - `src/Services/*.php`（5 個 service，不改）
  - `mcp/handler.php`（active HTTP adapter, Bearer auth 實際有做）
  - `mcp/stdio-server.php`（STDIO adapter）
  - `bin/test-mcp.php` / `bin/seed-test-data.php` / `bin/test-acceptance-criteria.php`
  - `database/migrate.php` + `database/migrations/001_create_tables.sql`
  - `config/mcp.php` + `.env.example`
- **Institutional learnings**: `.ai-memory/feedback_mcp_development.md`（freeze seed / STDERR-only logging 慣例）
- **Related gaps surfaced by research**:
  - `bin/run-acceptance-tests.sh` 僅實作 4/12 criteria，與 PHP 版不一致
  - `mcp/http-server.php` 為 dead code（README line 39 指向它是誤導）
