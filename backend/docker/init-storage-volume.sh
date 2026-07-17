#!/bin/sh
# Initialize the persistent Laravel storage volume (root only).
# Enforces gateway-traversable modes without world-writable (no 777).
set -eu

STORAGE_APP="${STORAGE_APP:-/var/www/backend/storage/app}"
PUBLIC_DIR="${STORAGE_APP}/public"
PRIVATE_DIR="${STORAGE_APP}/private"
NGINX_UID="${NGINX_UID:-101}"
NGINX_GID="${NGINX_GID:-101}"
WWW_UID="${WWW_UID:-82}"
WWW_GID="${WWW_GID:-82}"

fail() {
    echo "[storage-init] ERROR: $*" >&2
    exit 1
}

info() {
    echo "[storage-init] $*"
}

if [ "$(id -u)" -ne 0 ]; then
    fail "must run as root (compose storage-init uses user 0:0)"
fi

mkdir -p \
    "${STORAGE_APP}/backups/db" \
    "${STORAGE_APP}/backups/documents" \
    "${STORAGE_APP}/documents" \
    "${STORAGE_APP}/images" \
    "${PRIVATE_DIR}/quotations" \
    "${PUBLIC_DIR}/quotation-templates" \
    "${STORAGE_APP}/uploads-temp"

# Ownership stays with the PHP runtime (www-data = 82 on php:*-alpine).
chown -R "${WWW_UID}:${WWW_GID}" "${STORAGE_APP}"

# Start locked down (no other access), then open only what Nginx needs.
chmod -R u=rwX,g=rX,o= "${STORAGE_APP}"

# Nginx UID 101 must traverse storage/app to reach public/ (751 = rwxr-x--x).
chmod 751 "${STORAGE_APP}"

# Public disk: directories 755, files 644 (world-readable for gateway static serving).
if [ -d "${PUBLIC_DIR}" ]; then
    find "${PUBLIC_DIR}" -type d -exec chmod 755 {} +
    find "${PUBLIC_DIR}" -type f -exec chmod 644 {} +
fi

# Private disk must remain non-public (no other rwx).
chmod -R u=rwX,g=rX,o= "${PRIVATE_DIR}"

# Probe file for Nginx readability checks.
probe="${PUBLIC_DIR}/.nginx-read-probe"
printf 'ok\n' > "${probe}"
chown "${WWW_UID}:${WWW_GID}" "${probe}"
chmod 644 "${probe}"

mode_octal() {
    # Portable: prefer stat -c (GNU), fall back to busybox/stat -f.
    path="$1"
    if stat -c '%a' "${path}" >/dev/null 2>&1; then
        stat -c '%a' "${path}"
    elif stat -f '%OLp' "${path}" >/dev/null 2>&1; then
        stat -f '%OLp' "${path}"
    else
        ls -ld "${path}" | awk '{print $1}'
    fi
}

app_mode="$(mode_octal "${STORAGE_APP}")"
case "${app_mode}" in
    *751) ;;
    *) fail "storage/app mode is ${app_mode}, expected 751" ;;
esac

priv_mode="$(mode_octal "${PRIVATE_DIR}")"
case "${priv_mode}" in
    *751|*750|*700|*770|*710)
        # Accept owner/group-only; reject any world bit via numeric mask below.
        ;;
esac

# Reject world-readable/executable private tree.
priv_world="$(find "${PRIVATE_DIR}" \( -perm -0004 -o -perm -0001 -o -perm -0002 \) -print -quit || true)"
if [ -n "${priv_world}" ]; then
    fail "private path is world-accessible: ${priv_world}"
fi

# Actual access test as the gateway Nginx user (UID/GID 101), not root.
if ! command -v su-exec >/dev/null 2>&1; then
    fail "su-exec is required to probe Nginx UID ${NGINX_UID} access"
fi

if ! su-exec "${NGINX_UID}:${NGINX_GID}" sh -c "
    set -eu
    test -x '${STORAGE_APP}'
    test -r '${PUBLIC_DIR}'
    test -x '${PUBLIC_DIR}'
    test -r '${probe}'
    # Private must not be readable or listable by Nginx.
    if test -r '${PRIVATE_DIR}'; then
        echo 'private is readable by nginx' >&2
        exit 14
    fi
    if test -x '${PRIVATE_DIR}' && ls '${PRIVATE_DIR}' >/dev/null 2>&1; then
        echo 'private is traversable/listable by nginx' >&2
        exit 15
    fi
"; then
    fail "Nginx UID ${NGINX_UID} cannot access public storage (or can access private). Check modes on ${STORAGE_APP}."
fi

info "OK owner=${WWW_UID}:${WWW_GID} storage/app=${app_mode} public=755/644 private=restricted nginx_uid=${NGINX_UID} read_ok"

# Full contract check (symlink + modes + Nginx UID probe).
if [ -x /usr/local/bin/alektra-validate-storage ]; then
    /usr/local/bin/alektra-validate-storage
fi
