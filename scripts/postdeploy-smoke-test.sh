#!/usr/bin/env bash
set -Eeuo pipefail

app_url="${APP_URL:-https://erp.alektraepc.com}"
app_url="${app_url%/}"

[[ "$app_url" == https://* ]] || {
  printf 'APP_URL must use HTTPS for production smoke tests.\n' >&2
  exit 2
}

command -v curl >/dev/null 2>&1 || {
  printf 'curl is required.\n' >&2
  exit 2
}

work_dir="$(mktemp -d)"
trap 'rm -rf "$work_dir"' EXIT

request() {
  local name="$1"
  local url="$2"

  curl \
    --fail \
    --silent \
    --show-error \
    --location \
    --retry 5 \
    --retry-delay 3 \
    --retry-all-errors \
    --connect-timeout 10 \
    --max-time 30 \
    --dump-header "${work_dir}/${name}.headers" \
    --output "${work_dir}/${name}.body" \
    "$url"

  printf 'PASS %s\n' "$url"
}

request frontend "${app_url}/login"
request liveness "${app_url}/up"
request readiness "${app_url}/api/v1/health"

if ! tr -d '\r' <"${work_dir}/frontend.headers" | \
  awk 'BEGIN { IGNORECASE=1 } /^strict-transport-security:/ { found=1 } END { exit !found }'; then
  printf 'Strict-Transport-Security header is missing.\n' >&2
  exit 1
fi

if command -v jq >/dev/null 2>&1; then
  jq -e '.status == "healthy"' "${work_dir}/readiness.body" >/dev/null
fi

printf 'Production smoke tests passed for %s.\n' "$app_url"
