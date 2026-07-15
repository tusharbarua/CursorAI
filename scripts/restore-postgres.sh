#!/usr/bin/env bash
set -Eeuo pipefail

umask 077

if [[ $# -ne 1 ]]; then
  printf 'Usage: %s /path/to/backup.dump\n' "$0" >&2
  exit 2
fi

backup_file="$1"
[[ -r "$backup_file" && -s "$backup_file" ]] || {
  printf 'Backup is missing, unreadable, or empty: %s\n' "$backup_file" >&2
  exit 2
}

required=(DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD)
for name in "${required[@]}"; do
  if [[ -z "${!name:-}" ]]; then
    printf 'Required environment variable %s is not set.\n' "$name" >&2
    exit 2
  fi
done

for command_name in pg_restore psql sha256sum; do
  command -v "$command_name" >/dev/null 2>&1 || {
    printf 'Required command %s was not found.\n' "$command_name" >&2
    exit 2
  }
done

expected_confirmation="RESTORE ${DB_DATABASE}"
if [[ "${RESTORE_CONFIRM:-}" != "$expected_confirmation" ]]; then
  printf 'Restore blocked. Set RESTORE_CONFIRM=%q after reviewing the target.\n' "$expected_confirmation" >&2
  exit 3
fi

if [[ -f "${backup_file}.sha256" ]]; then
  (cd "$(dirname "$backup_file")" && sha256sum -c "$(basename "$backup_file").sha256")
fi

pg_restore --list "$backup_file" >/dev/null

export PGPASSWORD="$DB_PASSWORD"
export PGSSLMODE="${DB_SSLMODE:-prefer}"
export PGCONNECT_TIMEOUT="${PGCONNECT_TIMEOUT:-10}"

table_count="$(
  psql \
    --host="$DB_HOST" \
    --port="${DB_PORT:-5432}" \
    --username="$DB_USERNAME" \
    --dbname="$DB_DATABASE" \
    --no-psqlrc \
    --tuples-only \
    --no-align \
    --command="SELECT count(*) FROM pg_catalog.pg_tables WHERE schemaname NOT IN ('pg_catalog', 'information_schema');"
)"

if [[ "${table_count//[[:space:]]/}" != "0" ]]; then
  printf 'Restore blocked: target database %s is not empty. Create a new empty database for restoration.\n' "$DB_DATABASE" >&2
  exit 3
fi

pg_restore \
  --host="$DB_HOST" \
  --port="${DB_PORT:-5432}" \
  --username="$DB_USERNAME" \
  --dbname="$DB_DATABASE" \
  --exit-on-error \
  --single-transaction \
  --no-owner \
  --no-acl \
  "$backup_file"

printf 'Restore completed into database %s. Run application smoke tests now.\n' "$DB_DATABASE"
