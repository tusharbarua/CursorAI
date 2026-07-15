#!/usr/bin/env bash
set -Eeuo pipefail

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
repository_root="$(cd "${script_dir}/.." && pwd)"

required=(APP_KEY APP_URL FRONTEND_URL DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD REDIS_PASSWORD)
for name in "${required[@]}"; do
  value="${!name:-}"
  if [[ -z "$value" ]]; then
    printf 'Required environment variable %s is not set.\n' "$name" >&2
    exit 2
  fi
  if [[ "${value,,}" == *change_me* || "${value,,}" == *changeme* ]]; then
    printf 'Required environment variable %s still contains a placeholder.\n' "$name" >&2
    exit 2
  fi
done

[[ "${APP_ENV:-production}" == "production" ]] || {
  printf 'APP_ENV must be production.\n' >&2
  exit 2
}
[[ "${APP_DEBUG:-false}" == "false" ]] || {
  printf 'APP_DEBUG must be false.\n' >&2
  exit 2
}
[[ "$APP_URL" == https://* && "$FRONTEND_URL" == https://* ]] || {
  printf 'APP_URL and FRONTEND_URL must use HTTPS.\n' >&2
  exit 2
}
[[ "$DB_HOST" != "localhost" && "$DB_HOST" != "127.0.0.1" ]] || {
  printf 'DB_HOST must be the managed PostgreSQL internal hostname, not localhost.\n' >&2
  exit 2
}

command -v pg_isready >/dev/null 2>&1 || {
  printf 'pg_isready is required.\n' >&2
  exit 2
}

export PGPASSWORD="$DB_PASSWORD"
export PGSSLMODE="${DB_SSLMODE:-prefer}"
pg_isready \
  --host="$DB_HOST" \
  --port="${DB_PORT:-5432}" \
  --username="$DB_USERNAME" \
  --dbname="$DB_DATABASE" \
  --timeout=10

if command -v docker >/dev/null 2>&1; then
  docker compose \
    --file "${repository_root}/compose.dokploy.yml" \
    config --quiet
fi

if [[ "${SKIP_PREDEPLOY_BACKUP:-false}" != "true" ]]; then
  "${script_dir}/backup-postgres.sh"
else
  printf 'WARNING: pre-deploy backup explicitly skipped.\n' >&2
fi

printf 'Pre-deploy checks passed. Review pending migrations before running the release service.\n'
