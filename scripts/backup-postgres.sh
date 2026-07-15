#!/usr/bin/env bash
set -Eeuo pipefail

umask 077

required=(DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD)
for name in "${required[@]}"; do
  if [[ -z "${!name:-}" ]]; then
    printf 'Required environment variable %s is not set.\n' "$name" >&2
    exit 2
  fi
done

for command_name in pg_dump pg_restore sha256sum; do
  command -v "$command_name" >/dev/null 2>&1 || {
    printf 'Required command %s was not found.\n' "$command_name" >&2
    exit 2
  }
done

backup_dir="${BACKUP_DIR:-./backups/postgres}"
db_port="${DB_PORT:-5432}"
db_sslmode="${DB_SSLMODE:-prefer}"
retention_days="${BACKUP_RETENTION_DAYS:-14}"
timestamp="$(date -u +'%Y%m%dT%H%M%SZ')"
safe_database="${DB_DATABASE//[^a-zA-Z0-9_.-]/_}"
destination="${backup_dir}/${safe_database}_${timestamp}.dump"

mkdir -p "$backup_dir"
temporary="$(mktemp "${backup_dir}/.${safe_database}.XXXXXX")"
trap 'rm -f "$temporary"' EXIT

export PGPASSWORD="$DB_PASSWORD"
export PGSSLMODE="$db_sslmode"
export PGCONNECT_TIMEOUT="${PGCONNECT_TIMEOUT:-10}"

pg_dump \
  --host="$DB_HOST" \
  --port="$db_port" \
  --username="$DB_USERNAME" \
  --dbname="$DB_DATABASE" \
  --format=custom \
  --compress=9 \
  --no-owner \
  --no-acl \
  --file="$temporary"

[[ -s "$temporary" ]] || {
  printf 'Backup is empty; refusing to publish it.\n' >&2
  exit 1
}

pg_restore --list "$temporary" >/dev/null
mv "$temporary" "$destination"
sha256sum "$destination" >"${destination}.sha256"
chmod 600 "$destination" "${destination}.sha256"

if [[ "$retention_days" =~ ^[0-9]+$ ]] && (( retention_days > 0 )); then
  find "$backup_dir" -maxdepth 1 -type f \
    \( -name '*.dump' -o -name '*.dump.sha256' \) \
    -mtime "+${retention_days}" -delete
fi

printf 'Validated PostgreSQL backup created: %s\n' "$destination"
