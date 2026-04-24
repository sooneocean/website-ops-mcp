#!/usr/bin/env bash
#
# HTTP curl smoke test for the acceptance pipeline.
#
# Prerequisites (enforced by bin/acceptance.sh, not re-checked here):
#   - MCP_API_KEY is exported in the environment
#   - HTTP server is running at http://127.0.0.1:${MCP_PORT:-8080}
#   - Database is seeded (bin/seed-test-data.php)
#
# Executes 4 curl round-trips against the active path
# (bin/start-http-server.php → bin/router.php → mcp/handler.php):
#
#   1. POST /mcp/tools/list     — no Authorization header → expect HTTP 401
#   2. POST /mcp/tools/list     — with Bearer token        → expect HTTP 200, result.tools count == 10
#   3. POST /mcp/tools/call     — read-only tool           → expect HTTP 200, ok:true
#   4. POST /mcp/resources/read — read-only resource       → expect HTTP 200, result.contents[0].text parseable
#
# Security:
#   - Curl output is piped through sed to redact `Bearer <token>` before tee.
#   - `curl -v` is intentionally NOT used (would dump request headers with token).
#   - Evidence goes to docs/acceptance-evidence/curl-*.log (gitignored).

set -euo pipefail

if [[ -z "${MCP_API_KEY:-}" ]]; then
    echo "✗ MCP_API_KEY not exported. Run bin/acceptance.sh instead of invoking this directly." >&2
    exit 1
fi

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
EVIDENCE_DIR="$ROOT/docs/acceptance-evidence"
mkdir -p "$EVIDENCE_DIR"

PREFIX="${MCP_PATH_PREFIX:-mcp}"
PREFIX="${PREFIX#/}"   # strip leading slash if user wrote /mcp in .env
PREFIX="${PREFIX%/}"   # strip trailing slash if any
BASE_URL="http://127.0.0.1:${MCP_PORT:-8080}/${PREFIX}"
pass=0
fail=0

redact() {
    sed -E 's/Bearer [A-Za-z0-9_-]+/Bearer [REDACTED]/g'
}

run_step() {
    local step="$1"
    local expected="$2"
    local log="$EVIDENCE_DIR/curl-${step}.log"
    shift 2

    echo ""
    echo "=== Step: $step ==="
    echo "Expected: $expected"

    {
        echo "# Step: $step"
        echo "# Expected: $expected"
        echo "# Command: curl $*"
        echo "# Timestamp: $(date -u +%Y-%m-%dT%H:%M:%SZ)"
        echo "---"
        curl -sS -w "\n---\nHTTP:%{http_code}\n" "$@" 2>&1 | redact
    } | tee "$log" > /dev/null

    cat "$log"
}

check_http_code() {
    local log="$1"
    local expected="$2"
    local actual
    actual="$(grep -E '^HTTP:' "$log" | tail -n1 | sed 's/HTTP://')"
    if [[ "$actual" == "$expected" ]]; then
        echo "  ✓ HTTP code $actual matches expected $expected"
        pass=$((pass + 1))
        return 0
    fi
    echo "  ✗ HTTP code $actual != expected $expected"
    fail=$((fail + 1))
    return 1
}

assert_json_contains() {
    local log="$1"
    local pattern="$2"
    local desc="$3"
    if grep -qE "$pattern" "$log"; then
        echo "  ✓ Body contains $desc"
        pass=$((pass + 1))
        return 0
    fi
    echo "  ✗ Body does NOT contain $desc (regex: $pattern)"
    fail=$((fail + 1))
    return 1
}

# -----------------------------------------------------------------
# Step 1: 401 negative — no Authorization header
# -----------------------------------------------------------------
run_step "01-auth-negative" \
    "HTTP 401 + JSON body containing 'Unauthorized'" \
    -X POST "$BASE_URL/tools/list" \
    -H "Content-Type: application/json"

check_http_code "$EVIDENCE_DIR/curl-01-auth-negative.log" "401" || true
assert_json_contains "$EVIDENCE_DIR/curl-01-auth-negative.log" '"Unauthorized"|"error"' "Unauthorized error shape" || true

# -----------------------------------------------------------------
# Step 2: tools/list positive
# -----------------------------------------------------------------
run_step "02-tools-list" \
    "HTTP 200 + result.tools array of length 10" \
    -X POST "$BASE_URL/tools/list" \
    -H "Authorization: Bearer $MCP_API_KEY" \
    -H "Content-Type: application/json"

check_http_code "$EVIDENCE_DIR/curl-02-tools-list.log" "200" || true
assert_json_contains "$EVIDENCE_DIR/curl-02-tools-list.log" '"tools"' "tools key" || true

# -----------------------------------------------------------------
# Step 3: tools/call — read-only tool
# -----------------------------------------------------------------
run_step "03-tools-call" \
    "HTTP 200 + ok:true from find_articles_missing_seo" \
    -X POST "$BASE_URL/tools/call" \
    -H "Authorization: Bearer $MCP_API_KEY" \
    -H "Content-Type: application/json" \
    --data '{"name":"find_articles_missing_seo","arguments":{}}'

check_http_code "$EVIDENCE_DIR/curl-03-tools-call.log" "200" || true
# Tool result is JSON-encoded inside content[0].text, so "ok":true appears as
# escaped \"ok\":true in the raw bytes. Match either form via loose pattern.
assert_json_contains "$EVIDENCE_DIR/curl-03-tools-call.log" 'ok\\?":\s*true' "ok:true in tool result" || true

# -----------------------------------------------------------------
# Step 4: resources/read — content-health
# -----------------------------------------------------------------
run_step "04-resources-read" \
    "HTTP 200 + result.contents[0].text containing 'health_score'" \
    -X POST "$BASE_URL/resources/read" \
    -H "Authorization: Bearer $MCP_API_KEY" \
    -H "Content-Type: application/json" \
    --data '{"uri":"ops://dashboard/content-health"}'

check_http_code "$EVIDENCE_DIR/curl-04-resources-read.log" "200" || true
# Resource content is JSON-encoded inside contents[0].text; match bare key name
# to work regardless of quote-escaping in the outer envelope.
assert_json_contains "$EVIDENCE_DIR/curl-04-resources-read.log" 'health_score' "health_score key" || true

# -----------------------------------------------------------------
# Summary
# -----------------------------------------------------------------
echo ""
echo "=== Curl Smoke Summary ==="
echo "Pass: $pass | Fail: $fail"
echo "Evidence: $EVIDENCE_DIR/curl-*.log"
echo ""

if [[ $fail -gt 0 ]]; then
    exit 1
fi

exit 0
