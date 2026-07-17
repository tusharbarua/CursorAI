#!/bin/sh
# Validate persistent Laravel storage for the API runtime (usually www-data).
# Mode contract matches storage-init. Nginx UID probes run only when root + su-exec.
set -eu

APP_ROOT="${APP_ROOT:-/var/www/backend}"
STORAGE_PARENT="${APP_ROOT}/storage"
STORAGE_APP="${APP_ROOT}/storage/app"
PUBLIC_LINK="${APP_ROOT}/public/storage"
PUBLIC_TARGET="${STORAGE_APP}/public"
PRIVATE_ROOT="${STORAGE_APP}/private"
NGINX_UID="${NGINX_UID:-101}"
NGINX_GID="${NGINX_GID:-101}"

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

assert_mode() {
    path="$1"
    expected="$2"
    actual="$(mode_octal "${path}")"
    trimmed="$(printf '%s' "${actual}" | sed 's/^.*\([0-7][0-7][0-7]\)$/\1/')"
    if [ "${trimmed}" != "${expected}" ]; then
        fail "${path} mode is ${actual}, expected ${expected}"
    fi
}

if [ ! -d "${STORAGE_APP}" ]; then
    fail "persistent storage mount missing at ${STORAGE_APP}"
fi

if [ ! -d "${PUBLIC_TARGET}" ]; then
    fail "public disk directory missing at ${PUBLIC_TARGET}"
fi

if [ ! -d "${PRIVATE_ROOT}" ]; then
    fail "private disk directory missing at ${PRIVATE_ROOT}"
fi

if [ ! -L "${PUBLIC_LINK}" ]; then
    fail "${PUBLIC_LINK} is missing or is not a symlink. Rebuild the API image."
fi

link_target="$(readlink "${PUBLIC_LINK}" || true)"
case "${link_target}" in
    "${PUBLIC_TARGET}"|../storage/app/public|/var/www/backend/storage/app/public) ;;
    *) fail "${PUBLIC_LINK} points to '${link_target}'" ;;
esac

if [ ! -d "${PUBLIC_LINK}" ]; then
    fail "${PUBLIC_LINK} does not resolve to a directory"
fi

# Parent of the volume must stay traversable by Nginx in this container filesystem.
if [ "$(id -u)" -eq 0 ]; then
    chmod 755 "${STORAGE_PARENT}"
fi
assert_mode "${STORAGE_PARENT}" "755"
assert_mode "${STORAGE_APP}" "751"
assert_mode "${PUBLIC_TARGET}" "755"

priv_mode="$(mode_octal "${PRIVATE_ROOT}")"
priv_trimmed="$(printf '%s' "${priv_mode}" | sed 's/^.*\([0-7][0-7][0-7]\)$/\1/')"
case "${priv_trimmed}" in
    750|700|770|710) ;;
    *) fail "private mode is ${priv_mode}, expected 750 (or equivalent non-world)" ;;
esac

priv_world="$(find "${PRIVATE_ROOT}" \( -perm -0004 -o -perm -0001 -o -perm -0002 \) -print -quit || true)"
if [ -n "${priv_world}" ]; then
    fail "private path is world-accessible: ${priv_world}"
fi

uid="$(id -u)"
probe_write() {
    dir="$1"
    label="$2"
    probe="${dir}/.alektra-write-check.$$"
    if ! touch "${probe}" 2>/dev/null; then
        fail "${label} is not writable by uid=${uid} at ${dir}"
    fi
    rm -f "${probe}"
}

mkdir -p "${PRIVATE_ROOT}/quotations" "${PUBLIC_TARGET}/quotation-templates" 2>/dev/null || true
chmod 755 "${PUBLIC_TARGET}" 2>/dev/null || true
chmod 755 "${PUBLIC_TARGET}/quotation-templates" 2>/dev/null || true

probe_write "${PUBLIC_TARGET}" "storage/app/public"
probe_write "${PRIVATE_ROOT}" "storage/app/private"
probe_write "${STORAGE_APP}/documents" "storage/app/documents"
probe_write "${APP_ROOT}/storage/framework/cache/data" "storage/framework/cache"
probe_write "${APP_ROOT}/bootstrap/cache" "bootstrap/cache"

# Root-only: re-assert volume modes and probe as numeric Nginx UID/GID.
if [ "$(id -u)" -eq 0 ]; then
    chmod 755 "${STORAGE_PARENT}"
    chmod 751 "${STORAGE_APP}"
    find "${PUBLIC_TARGET}" -type d -exec chmod 755 {} \;
    find "${PUBLIC_TARGET}" -type f -exec chmod 644 {} \;
    chmod 750 "${PRIVATE_ROOT}"
    chmod 750 "${PRIVATE_ROOT}/quotations"

    if ! command -v su-exec >/dev/null 2>&1; then
        fail "su-exec is missing from the backend image"
    fi

    probe="${PUBLIC_TARGET}/.gateway-access-probe"
    printf 'probe\n' > "${probe}"
    chown 82:82 "${probe}" 2>/dev/null || chown www-data:www-data "${probe}"
    chmod 644 "${probe}"

    if ! su-exec "${NGINX_UID}:${NGINX_GID}" test -x "${STORAGE_APP}"; then
        fail "UID ${NGINX_UID} cannot traverse storage/app"
    fi
    if ! su-exec "${NGINX_UID}:${NGINX_GID}" test -x "${PUBLIC_TARGET}"; then
        fail "UID ${NGINX_UID} cannot traverse storage/app/public"
    fi
    if ! su-exec "${NGINX_UID}:${NGINX_GID}" test -r "${probe}"; then
        fail "UID ${NGINX_UID} cannot read public probe"
    fi
    if su-exec "${NGINX_UID}:${NGINX_GID}" test -x "${PRIVATE_ROOT}"; then
        fail "UID ${NGINX_UID} can access private storage"
    else
        info "private access correctly denied"
    fi

    rm -f "${probe}"
    info "OK symlink=${PUBLIC_LINK}; storage/app=751; nginx_uid=${NGINX_UID} read_ok; private=restricted"
else
    info "OK symlink=${PUBLIC_LINK}; storage/app=751; public=755; private=${priv_trimmed}; runtime uid=${uid}"
fi
