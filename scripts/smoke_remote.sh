#!/usr/bin/env bash
# Live smoke test against a running Python AI service (deploy-mandiri verification).
# Usage: ./scripts/smoke_remote.sh http://127.0.0.1:19090
# Token comes ONLY from SKINFIT_AI_SERVICE_TOKEN env var; never echoed or saved.
set -u

: "${SKINFIT_AI_SERVICE_TOKEN:?SKINFIT_AI_SERVICE_TOKEN environment variable is required}"
BASE_URL="${1:?usage: $0 BASE_URL}"
script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PAYLOAD="$script_dir/rank_example_payload.json"

if [[ ! -f "$PAYLOAD" ]]; then
  echo "FAIL payload file not found: $PAYLOAD"
  exit 1
fi

fail=0
note() { printf '%s\n' "$1"; }

http_code() { curl -s -o /dev/null -w "%{http_code}" "$@"; }

# 1. GET /health (unauthenticated)
code=$(http_code "$BASE_URL/health")
if [[ "$code" == "200" ]]; then note "PASS GET /health -> $code"; else note "FAIL GET /health -> $code"; fail=1; fi

# 2. GET /ready (unauthenticated) + taxonomy_version in body
ready_code=$(http_code "$BASE_URL/ready")
ready_body=$(curl -s "$BASE_URL/ready")
if [[ "$ready_code" == "200" && "$ready_body" == *"taxonomy_version"* ]]; then
  note "PASS GET /ready -> $ready_code (taxonomy_version present)"
else
  note "FAIL GET /ready -> $ready_code body=$ready_body"
  fail=1
fi

# 3. POST /api/v1/rank without token (must be rejected)
no_token_code=$(http_code -H 'Content-Type: application/json' --data @"$PAYLOAD" "$BASE_URL/api/v1/rank")
if [[ "$no_token_code" == "401" ]]; then
  note "PASS POST /api/v1/rank no token -> $no_token_code"
else
  note "FAIL POST /api/v1/rank no token -> $no_token_code (expected 401)"
  fail=1
fi

# 4. POST /api/v1/rank with token (200; print status and top 3 items only)
resp=$(curl -s -w "\n%{http_code}" -H "Content-Type: application/json" -H "X-Service-Token: $SKINFIT_AI_SERVICE_TOKEN" --data @"$PAYLOAD" "$BASE_URL/api/v1/rank")
status="${resp##*$'\n'}"
body="${resp%$'\n'*}"
if [[ "$status" == "200" ]]; then
  note "PASS POST /api/v1/rank token -> $status"
  python3 - "$body" <<'PY'
import json, sys
body = sys.argv[1]
try:
    data = json.loads(body)
    ranked = data.get('ranked', [])[:3]
    print("top3:", ", ".join(f"{r.get('product_id')}={r.get('score')} rank={r.get('rank')}" for r in ranked))
except Exception as e:
    print("parse warning:", e)
PY
else
  note "FAIL POST /api/v1/rank token -> $status body=$body"
  fail=1
fi

if [[ "$fail" -ne 0 ]]; then
  echo "SMOKE_RESULT=FAIL"
  exit 1
else
  echo "SMOKE_RESULT=PASS"
  exit 0
fi
