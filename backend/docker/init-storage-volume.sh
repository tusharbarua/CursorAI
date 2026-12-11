#!/bin/sh
# Initialize the persistent Laravel storage volume (root only).
# Modes: storage/app=751, public dirs=755/files=644, private=750 (no world access).
# Gateway Nginx runs as numeric UID/GID 101:101 (no /etc/passwd entry required).
set -eu

APP_ROOT="${APP_ROOT:-/var/www/backend}"
STORAGE_PARENT="${APP_ROOT}/storage"
STORAGE_APP="${STORAGE_APP:-${APP_ROOT}/storage/app}"
PUBLIC_DIR="${STORAGE_APP}/public"
PRIVATE_DIR="${STORAGE_APP}/private"
PROBE="${PUBLIC_DIR}/.gateway-access-probe"
NGINX_UID="${NGINX_UID:-101}"
NGINX_GID="${NGINX_GID:-101}"
WWW_UID="${WWW_UID:-82}"
WWW_GID="${WWW_GID:-82}"

fail() {
    echo "[alektra-storage] ERROR: $*" >&2
    exit 1
}

info() {
    echo "[alektra-storage] $*"
}

mode_octal() {
    path="$1"
    if stat -c '%a' "${path}" >/dev/null 2>&1; then
        stat -c '%a' "${path}"
    elif stat -f '%OLp' "${path}" >/dev/null 2>&1; then
        stat -f '%OLp' "${path}"
    else
        fail "cannot determine mode for ${path}"
    fi
}

owner_ids() {
    path="$1"
    if stat -c '%u:%g' "${path}" >/dev/null 2>&1; then
        stat -c '%u:%g' "${path}"
    else
        stat -f '%u:%g' "${path}"
    fi
}

print_path_state() {
    path="$1"
    if [ -e "${path}" ]; then
        info "path ${path} mode=$(mode_octal "${path}") owner=$(owner_ids "${path}")"
    else
        info "path ${path} MISSING"
    fi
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

# Parent of the volume mount must be traversable by Nginx (image layer, not the volume).
# Without this, UID 101 cannot reach storage/app even when app itself is 751.
chmod 755 "${STORAGE_PARENT}"
chown "${WWW_UID}:${WWW_GID}" "${STORAGE_PARENT}"

# Ownership stays with the PHP runtime (www-data = 82 on php:*-alpine).
chown -R "${WWW_UID}:${WWW_GID}" "${STORAGE_APP}"

# Apply the public/shared contract only outside private/.
# Do NOT chmod -R the entire storage/app tree: that would widen intentional
# private 0600 files to group-readable 0640.
chmod 751 "${STORAGE_APP}"
for shared in backups documents images public uploads-temp; do
    if [ -d "${STORAGE_APP}/${shared}" ]; then
        find "${STORAGE_APP}/${shared}" -type d -exec chmod u=rwX,g=rX,o= {} \;
        find "${STORAGE_APP}/${shared}" -type f -exec chmod u=rw,g=r,o= {} \;
    fi
done

# Public disk: directories 755, files 644 (Nginx-readable).
find "${PUBLIC_DIR}" -type d -exec chmod 755 {} \;
# BusyBox find -exec + can fail with status 1 when there are zero files; use \; .
find "${PUBLIC_DIR}" -type f -exec chmod 644 {} \;

# Private remains restricted. Stay on this filesystem (-xdev).
# BusyBox find: -type f never matches symlinks (type l), so link targets are not chmod'd.
# Strip world bits from offenders only; do not force 0640 onto already-stricter 0600 files.
chmod 750 "${PRIVATE_DIR}"
chmod 750 "${PRIVATE_DIR}/quotations"
find "${PRIVATE_DIR}" -xdev -mindepth 1 -type d -exec chmod 750 {} \;
find "${PRIVATE_DIR}" -xdev -type d \( -perm -0004 -o -perm -0002 -o -perm -0001 \) -exec chmod o-rwx {} \;
find "${PRIVATE_DIR}" -xdev -type f \( -perm -0004 -o -perm -0002 -o -perm -0001 \) -exec chmod o-rwx {} \;

info "effective modes before UID ${NGINX_UID} checks:"
print_path_state "${STORAGE_PARENT}"
print_path_state "${STORAGE_APP}"
print_path_state "${PUBLIC_DIR}"
print_path_state "${PRIVATE_DIR}"
print_path_state "${PRIVATE_DIR}/quotations"

if ! command -v su-exec >/dev/null 2>&1; then
    fail "su-exec is missing from the backend image (required for numeric UID ${NGINX_UID} probes)"
fi

# Create public probe before testing; remove afterward.
printf 'probe\n' > "${PROBE}"
chown "${WWW_UID}:${WWW_GID}" "${PROBE}"
chmod 644 "${PROBE}"

# Separate checks — never combine public success with expected private denial under set -e.
if ! su-exec "${NGINX_UID}:${NGINX_GID}" test -x "${STORAGE_APP}"; then
    fail "UID ${NGINX_UID} cannot traverse storage/app (mode=$(mode_octal "${STORAGE_APP}"); parent storage mode=$(mode_octal "${STORAGE_PARENT}"))"
fi
info "UID ${NGINX_UID} can traverse storage/app"

if ! su-exec "${NGINX_UID}:${NGINX_GID}" test -x "${PUBLIC_DIR}"; then
    fail "UID ${NGINX_UID} cannot traverse storage/app/public (mode=$(mode_octal "${PUBLIC_DIR}"))"
fi
info "UID ${NGINX_UID} can traverse storage/app/public"

if ! su-exec "${NGINX_UID}:${NGINX_GID}" test -r "${PROBE}"; then
    fail "UID ${NGINX_UID} cannot read public probe (mode=$(mode_octal "${PROBE}"))"
fi
info "UID ${NGINX_UID} can read public probe"

# Expected denial: do not let a non-zero test status abort the script.
if su-exec "${NGINX_UID}:${NGINX_GID}" test -x "${PRIVATE_DIR}"; then
    fail "UID ${NGINX_UID} can traverse private storage (mode=$(mode_octal "${PRIVATE_DIR}"))"
fi
if su-exec "${NGINX_UID}:${NGINX_GID}" test -r "${PRIVATE_DIR}"; then
    fail "UID ${NGINX_UID} can read private storage (mode=$(mode_octal "${PRIVATE_DIR}"))"
fi
info "private access correctly denied for UID ${NGINX_UID}"

rm -f "${PROBE}"

info "initialization complete owner=${WWW_UID}:${WWW_GID} storage/app=$(mode_octal "${STORAGE_APP}") public=$(mode_octal "${PUBLIC_DIR}") private=$(mode_octal "${PRIVATE_DIR}")"
