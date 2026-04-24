#!/usr/bin/env bash
#
# Canonical Acceptance Orchestrator — 2026-04-23
#
# Runs the full acceptance pipeline from a clean repo to a populated
# evidence folder. Designed to be the single entry point:
#
#   bash bin/acceptance.sh
#
# Pipeline (all steps enforced; failure at any step aborts with context):
#   Pre-flight:
#     1. bash environment check
#     2. vendor/autoload.php present (composer install)
#     3. .env present + not using example placeholder
#     4. source + export env vars (so child PHP processes see them)
#     5. strong-key gate on MCP_API_KEY (length >= 32, not default)
#     6. PHP >= 8.1
#
#   DB + migrations:
#     7. docker compose up -d + wait for healthy (max 120s)
#     8. migrate (first run)
#     9. information_schema snapshot A
#    10. migrate (second run)
#    11. snapshot B + diff must be empty (R3)
#    12. seed
#
#   Smoke + HTTP:
#    13. bin/test-mcp.php            (no-DB smoke)
#    14. bin/test-stdio-roundtrip.php (R7 STDIO real round-trip)
#    15. start HTTP server (php -S directly, bypassing start-http-server.php wrapper)
#    16. wait for port open
#    17. bind verification (127.0.0.1 only)
#    18. bin/acceptance-curl-smoke.sh (R8 / R11)
#
#   Harness + cleanup:
#    19. bin/test-acceptance-criteria.php (12 criteria, Expected vs Actual)
#    20. trap-driven cleanup on exit (kill HTTP_PID, docker compose down)
#
# Re-run contract:
#   This script MUST be run end-to-end. If you abort mid-run and re-run
#   only part, you must first `php bin/seed-test-data.php` to reset state.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

step() {
    echo ""
    echo "=============================================================="
    echo "  $1"
    echo "=============================================================="
}

fail() {
    echo "✗ ABORT: $1" >&2
    exit 1
}

# -----------------------------------------------------------------
# Cleanup trap (runs on any exit, including failures)
# -----------------------------------------------------------------
HTTP_PID=""
cleanup() {
    local rc=$?
    if [[ -n "$HTTP_PID" ]]; then
        if command -v taskkill >/dev/null 2>&1; then
            # Windows: kill the process tree to catch `php -S` children
            taskkill //F //T //PID "$HTTP_PID" >/dev/null 2>&1 || true
        else
            kill -- -"$HTTP_PID" 2>/dev/null || kill "$HTTP_PID" 2>/dev/null || true
        fi
    fi
    docker compose down >/dev/null 2>&1 || true
    if [[ $rc -ne 0 ]]; then
        echo ""
        echo "Pipeline exited with code $rc. See output above for the failing step."
    fi
}
trap cleanup EXIT

# -----------------------------------------------------------------
# Pre-flight
# -----------------------------------------------------------------
step "Pre-flight 1/6: bash environment"
[[ -n "${BASH_VERSION:-}" ]] || fail "Run under bash (Git Bash / WSL / native), not cmd or PowerShell."
echo "  bash $BASH_VERSION"

step "Pre-flight 2/6: vendor/autoload.php"
[[ -f "$ROOT/vendor/autoload.php" ]] || fail "vendor/ missing. Run: composer install"
echo "  vendor/autoload.php found"

step "Pre-flight 3/6: .env present"
[[ -f "$ROOT/.env" ]] || fail ".env missing. Copy from .env.example and fill real values."
echo "  .env found"

step "Pre-flight 4/6: load + export env"
set -a
# shellcheck disable=SC1091
source "$ROOT/.env"
set +a
: "${MCP_API_KEY:?MCP_API_KEY not set in .env}"
: "${DB_DSN:?DB_DSN not set in .env}"
: "${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD not set in .env (required by docker-compose.yml)}"
echo "  env loaded (MCP_API_KEY len=${#MCP_API_KEY}, DB_DSN=<redacted>)"

step "Pre-flight 5/6: strong MCP_API_KEY"
if [[ "$MCP_API_KEY" == "replace-with-strong-secret" ]]; then
    fail "MCP_API_KEY is still the example placeholder. Run: openssl rand -hex 32"
fi
if [[ ${#MCP_API_KEY} -lt 32 ]]; then
    fail "MCP_API_KEY length ${#MCP_API_KEY} < 32. Use a stronger key: openssl rand -hex 32"
fi
echo "  MCP_API_KEY passes strength gate"

step "Pre-flight 6/6: PHP >= 8.1"
PHP_VER="$(php -r 'echo PHP_VERSION;')"
if php -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);'; then
    echo "  PHP $PHP_VER"
else
    fail "PHP $PHP_VER < 8.1 required by composer.json"
fi

# -----------------------------------------------------------------
# DB + migrations
# -----------------------------------------------------------------
step "DB 7/12: docker compose up -d + wait for healthy (max 120s)"
docker compose up -d

waited=0
until docker compose ps --format json 2>/dev/null | grep -q '"Health":"healthy"' \
   || docker compose ps 2>/dev/null | grep -q 'healthy'; do
    sleep 3
    waited=$((waited + 3))
    if [[ $waited -ge 120 ]]; then
        echo ""
        echo "--- docker compose ps ---"
        docker compose ps || true
        echo "--- docker compose logs --tail=40 mysql ---"
        docker compose logs --tail=40 mysql || true
        fail "MySQL not healthy after 120s. Fallback: stop Docker, install native MySQL, set .env DSN to port=33066 (or your choice), re-run."
    fi
    echo "  waiting... ($waited s)"
done
echo "  MySQL healthy after ${waited}s"

step "DB 8/12: first migrate"
php database/migrate.php

step "DB 9/12: information_schema snapshot A"
SNAP_QUERY="SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='website_ops' UNION ALL SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME,NON_UNIQUE,'' FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='website_ops' ORDER BY 1,2,3"
docker compose exec -T mysql mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N -e "$SNAP_QUERY" > /tmp/schema-a.txt 2>/dev/null \
    || fail "snapshot A failed"
echo "  snapshot rows: $(wc -l < /tmp/schema-a.txt)"

step "DB 10/12: second migrate (idempotency check)"
php database/migrate.php

step "DB 11/12: snapshot B + diff (R3 evidence)"
docker compose exec -T mysql mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N -e "$SNAP_QUERY" > /tmp/schema-b.txt 2>/dev/null \
    || fail "snapshot B failed"
if ! diff -q /tmp/schema-a.txt /tmp/schema-b.txt >/dev/null; then
    echo "--- diff schema A vs B ---"
    diff /tmp/schema-a.txt /tmp/schema-b.txt || true
    fail "migrate.php is NOT idempotent: information_schema differs between runs"
fi
echo "  schema A == B (migrate idempotent)"

step "DB 12/12: seed"
php bin/seed-test-data.php

# -----------------------------------------------------------------
# Smoke + HTTP
# -----------------------------------------------------------------
step "Smoke 13/20: bin/test-mcp.php (no-DB smoke)"
php bin/test-mcp.php

step "Smoke 14/20: bin/test-stdio-roundtrip.php (STDIO real round-trip)"
php bin/test-stdio-roundtrip.php

step "HTTP 15/20: start HTTP server (php -S direct, no wrapper)"
PORT="${MCP_PORT:-8080}"
HTTP_LOG="/tmp/http-server.log"
php -S "127.0.0.1:$PORT" -t "$ROOT" "$ROOT/bin/router.php" > "$HTTP_LOG" 2>&1 &
HTTP_PID=$!
echo "  HTTP_PID=$HTTP_PID, log=$HTTP_LOG"

step "HTTP 16/20: wait for port $PORT"
PFX="${MCP_PATH_PREFIX:-mcp}"
PFX="${PFX#/}"
PFX="${PFX%/}"
waited=0
until curl -sS -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/$PFX" 2>/dev/null | grep -qE '^(200|401)$'; do
    sleep 0.5
    waited=$((waited + 1))
    if [[ $waited -ge 20 ]]; then
        echo "--- $HTTP_LOG ---"
        cat "$HTTP_LOG" || true
        fail "HTTP server did not start within 10s"
    fi
done
echo "  HTTP server responding"

step "HTTP 17/20: bind verification (127.0.0.1 only)"
if command -v netstat >/dev/null 2>&1; then
    if netstat -ano 2>/dev/null | grep -qE "127\.0\.0\.1:$PORT\b"; then
        echo "  bound to 127.0.0.1:$PORT ✓"
    elif netstat -ano 2>/dev/null | grep -qE ":$PORT\b"; then
        netstat -ano | grep -E ":$PORT\b" || true
        fail "HTTP server bound to non-loopback interface. Check MCP_HOST in .env."
    else
        echo "  netstat didn't find $PORT — relying on prior curl success"
    fi
else
    echo "  netstat not available; skip (prior curl 401/200 proved it's listening)"
fi

step "HTTP 18/20: curl smoke"
bash "$ROOT/bin/acceptance-curl-smoke.sh"

# -----------------------------------------------------------------
# Harness
# -----------------------------------------------------------------
step "Harness 19/20: bin/test-acceptance-criteria.php (12 criteria)"
php bin/test-acceptance-criteria.php

step "Done 20/20: acceptance pipeline complete"
echo ""
echo "  Evidence: docs/acceptance-evidence/curl-*.log"
echo "  Schema snapshots: /tmp/schema-a.txt, /tmp/schema-b.txt"
echo "  HTTP server log: $HTTP_LOG"
echo ""
echo "Next steps:"
echo "  1. Fill in docs/brainstorms/2026-04-23-acceptance-results.md with Expected/Actual pairs."
echo "  2. Run manual spot-check protocol for criteria 3, 5, 8, 10 (see Unit 7 in the plan)."
echo "  3. If any P0 defect triggered and was fixed mid-run, re-run this script end-to-end to confirm green."
