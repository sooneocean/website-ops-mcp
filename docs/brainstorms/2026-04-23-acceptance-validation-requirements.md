---
date: 2026-04-23
topic: acceptance-validation
---

# Website Ops MCP — Acceptance 驗收 v1

## Problem Frame

專案 6 phase 於 2026-04-07 標記完成，但從未實際驗證過。`bin/test-acceptance-criteria.php`、`database/migrate.php`、MCP server（STDIO / HTTP）、MCP client 端到端流程——全部只是 code written 而非 code tested。PROJECT_STATUS.md 的綠勾是 vibe 產物，不是驗收結果。

**目標 target**：本人自己的 blog / CMS（具體形態於下一輪「schema 對齊」釐清）。本輪驗收為下一輪「真實 CMS 接線」鋪路，確保核心 pipeline（docker-up → migrate → seed → smoke → acceptance）能在孤立環境穩定重現。

在討論任何功能擴展（audit log、unpublish、MCP spec 對齊、schema 對齊真實 CMS 等）之前，需先讓這個系統面對現實並通過驗收，以真實的 defect list 取代空想的 roadmap。

## User Flow（驗收流程）

```mermaid
flowchart TB
    Z[composer install<br/>vendor/ 就緒] --> A[建立 docker-compose.yml<br/>MySQL 8 + utf8mb4 + healthcheck]
    A --> B[docker compose up -d]
    B --> BW[wait for MySQL healthy<br/>mysqladmin ping]
    BW --> C[php database/migrate.php<br/>建 8 張表]
    C --> D[php bin/seed-test-data.php<br/>塞測試資料]
    D --> E[php bin/test-mcp.php<br/>無 DB smoke]
    E --> F[php bin/test-acceptance-criteria.php<br/>12 criteria]
    F --> G{全綠?}
    G -->|是| H[curl smoke：tools/list<br/>+ 唯讀 tool + 唯讀 resource]
    G -->|否| I[記錄 defect 至 ACCEPTANCE_RESULTS.md]
    I --> J{blocking + 單檔可修?}
    J -->|是 P0| K[當場修 + 重跑]
    J -->|否| F
    H --> L[產出驗收報告<br/>含下輪接真實 CMS 的工作清單]
```

## Requirements

**環境建置**
- R0. 執行 `composer install` 完成、`vendor/autoload.php` 存在；驗證 PHP 版本 ≥ 8.1 且 composer platform-check 通過（後續所有 `php ...` 指令前置條件）。
- R1. 新增 `docker-compose.yml` 於 repo 根目錄，提供 MySQL 8 service，包含：
  - port 對外映射（預設 3306，若本機衝突改用 33066）
  - utf8mb4 charset / `utf8mb4_unicode_ci` collation
  - `MYSQL_ROOT_PASSWORD` / `MYSQL_DATABASE` / `MYSQL_USER` / `MYSQL_PASSWORD` 四個 env var 對齊 `.env.example` 的 DSN
  - `healthcheck`（`mysqladmin ping`）讓 `migrate.php` 前可等待 ready 狀態
- R2. `.env.example` 對齊 Docker MySQL 的 host/port/credentials，保留 comment 說明「本機原生 MySQL 可覆蓋哪些值」。
- R3. 驗證 `database/migrate.php` 可在全新 Docker MySQL 上 idempotent 執行兩次無錯，8 張表齊全；evidence 不只是 exit code，還要對比兩次執行後 `information_schema.tables`/`columns` 快照 diff 為空。

**驗收執行**
- R4. `bin/test-mcp.php`（無 DB smoke）執行通過：Tools=10 / Resources=5 / Prompts=3 定義正確。
- R5. `bin/seed-test-data.php` 在 migrate 完成後產生 **frozen contract**（2026-04-23 定版）：1 tag_library (id=1) / 3 tags (id=1 AI, id=2 SEO, id=3 Marketing) / 1 category (id=1 slug=technology) / 3 articles (id=1 draft, id=2 published with SEO, id=3 published no SEO) / 2 article_tags (article 2 ↔ tags 1,2)。此 contract 為 12 criteria 的 hardcoded id 依賴，**變更必須同步更新 `bin/test-acceptance-criteria.php`**。選擇凍結而非擴充：institutional learning + research 查證所有 hardcoded id 都對得上 seed 輸出。
- R6. `bin/test-acceptance-criteria.php` 執行全部 12 criteria：
  - **每個 criterion 必須輸出「期望值：X / 實際值：Y」**，非只印 pass/fail（防止 silent-pass 假綠）
  - 手動抽驗至少 3 個 criterion（至少涵蓋 criterion 3、5、8）的 assertion 邏輯，人眼對照 DB 狀態 vs 腳本判定，避免驗收器本身寫反
  - planning 階段需反向從腳本列出 12 criteria 清單並確認覆蓋度
- R7. STDIO server（`mcp/stdio-server.php`）可接受 JSON-RPC `initialize`、`tools/list`、`resources/list`、`prompts/list` 請求並回正確內容。
- R8. HTTP server（`bin/start-http-server.php` → `bin/router.php` → `mcp/handler.php`）啟動後，帶 Bearer token 的請求可實際 round-trip 至少一個唯讀 tool 與 resource read。**具體 endpoint 於 planning 階段從 handler.php 反查確認**（現況 `POST /mcp` 只回 ready 訊息、tool 呼叫可能需 `POST /mcp/tools/call` 帶 `{name, arguments}` body）。同時驗證 criterion 2 不只檢查 config 值，而有實際 HTTP 401/200 對照。

**Defect 處理**
- R9. 產出 `docs/brainstorms/2026-04-23-acceptance-results.md` 作為驗收報告，必含：12 criteria 表格（pass/fail/期望值/實際值）、defect list（blocking / non-blocking + 一行描述）。「根因初判」與「建議修復順序」**僅當 defect 數 > 5 時才加**，避免為空內容填空洞模板。
- R10. Defect 分類採二維 P0 定義：
  - **P0 = blocking-and-localised**：阻塞 ≥ 2 個後續 criteria **AND** 修復 diff 限於單一檔案 / 不跨 service 邊界 → 當場修、重跑
  - **P0' = blocked-by-architecture**：阻塞但修復需跨 service / 大改 → 不修，入 defect list 留下一輪
  - **non-blocking**：不阻塞的任何 defect → 只記錄

**收尾**
- R11. 產生一次 HTTP 層端到端 evidence：curl 腳本帶 Bearer token，依序呼叫 `tools/list` → 一個唯讀 tool（`find_articles_missing_seo`）→ 一個 resource read（`ops://dashboard/content-health`），保存 request/response log 為 evidence。**不含 write 操作、不接真 MCP client**（Claude Desktop / Cursor 整合與 MCP spec 對齊合併到下一輪「真實 CMS 接線」一起做）。

## Success Criteria

- 12 個 acceptance criteria 全部至少跑過一次，每個結果（pass/fail）附 evidence（stdout / log / screenshot）且輸出包含「期望值 vs 實際值」
- 所有 P0 defect 已修復，系統能在全新 clone 後以一份書面化的 step sequence（預估 6–8 步）從零跑到 acceptance 全綠；若步數 > 8，需提供 `bin/acceptance.sh` 或 Makefile 收斂
- Defect list 產出後，能基於事實判斷**現有 code 的 bug 修復優先順序**（strategic feature 決策如 audit log / unpublish / spec 升級另開軌道，本輪不承諾回答）
- 驗收結束時能明確回答：**下一輪「接到本人真實 blog/CMS」需要做的最小工作清單**是什麼（schema diff、真 MCP client 驗證、spec 對齊範圍等）

## Scope Boundaries

- **不做**：audit log 實作、unpublish/archive tool、production 部署、schema 對齊真實 CMS。這些等驗收結果出來 + 下一輪 brainstorm。
- **不做**：接真實 MCP client（Claude Desktop / Cursor）；R11 只用 curl 走 HTTP layer。真實 client 整合與 MCP spec 對齊合併到下一輪「真實 CMS 接線」處理。
- **不做**：重構既有 service 程式碼；驗收過程只修「能在 P0 定義內」的 bug，不做品質改進或 refactor（P0 定義見 R10）。
- **不做**：CI pipeline 設定；先確認 local 能跑，CI 下一輪再談。

## Key Decisions

- **Docker MySQL 而非本機/SQLite**：乾淨、可重現、不汙染本機環境；schema 用了 ENUM / InnoDB / utf8mb4，SQLite 無法忠實模擬。若 Docker 無法起，改用本機原生 MySQL + port 33066 作為 fallback（不改用 SQLite）。
- **驗收優先於擴展 + 明確 user target**：target 是本人自己的 blog/CMS（下一輪對齊 schema），本輪先把 in-repo pipeline 跑穩。在 defect list 產出前，任何新功能決策都是沒資訊下的賭博。
- **R11 只做 curl smoke，真 MCP client 延後**：避開「MCP spec 版本 vs Claude Desktop 相容性」未驗證的單點，不冒「client 初始化直接 reject、驗收卡死」的風險。
- **P0 二維定義（見 R10）**：(a) 阻塞 ≥ 2 個後續 criteria **AND** (b) 修復 diff 在單一檔案 / 不跨 service 邊界。兩條件同時成立才當場修。(a) 成立但 (b) 不成立的 defect 標為 `blocked-by-architecture` 不修，入 defect list。避免「當場修 P0」與「不重構 service」互相打架。

## Dependencies / Assumptions

- 本機已裝 Docker Desktop（Windows 11 環境）；若 Docker 無法起（WSL2 / 授權 / port 衝突）需有 fallback 路徑（見 Outstanding Questions）
- PHP 8.1+ 與 Composer 已安裝（`vendor/` 現況未建立，已由 R0 顯式處理）
- `.ai-memory/` 是本機 AI 工具產物，不納入驗收範圍

## Outstanding Questions

### Resolve Before Planning

_(無)_

### Deferred to Planning

- [Affects R1][Technical] `docker-compose.yml` 是否需同時起 phpMyAdmin / Adminer 供人工檢查，還是純 MySQL 即可？
- [Affects R1][Technical] Docker 無法起時的 fallback 執行步驟（本機原生 MySQL + port 33066）需具體命令化。
- [Affects R5,R6][Needs research] Planning 需讀 `bin/test-acceptance-criteria.php` 反向列出 12 criteria 清單、實際資料依賴、assertion 邏輯；同時決定 seed 擴充 vs 凍結。
- [Affects R8][Needs research] Planning 需讀 `mcp/handler.php` + `bin/router.php` 確認活躍 HTTP 路徑、tool 呼叫的 endpoint 與 body shape、Bearer token 驗證位置。
- [Affects R11][Technical] curl 腳本執行順序與 R6 acceptance 的交互：是否需要「每輪驗收前 truncate + re-seed」避免測試污染。
- [Affects R9][Needs research] `test-acceptance-criteria.php` criterion 11/12 檢查 DEPLOYMENT.md / TESTING.md / ACCEPTANCE.md 的存在；若內容品質不符合語意預期但檔案存在，該算 pass 還是 non-blocking defect？

### Deferred to Next Round（下一輪 brainstorm）

- 對齊本人 blog/CMS 的真實 schema（diff 當前 8 表 vs 實際 CMS 表結構）
- MCP spec 對齊最新版本（`protocolVersion` 字串、capabilities 欄位完整性）
- 真實 MCP client（Claude Desktop / Cursor）接入驗證
- unpublish / archive tool、audit log 實作

## Next Steps

→ `/ce:plan` for structured implementation planning
