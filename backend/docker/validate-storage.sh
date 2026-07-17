#!/bin/sh
# Validate persistent Laravel storage mounts and the public/storage symlink.
# When run as root, also probes gateway Nginx UID 101 via su-exec.
# When run as www-data (API entrypoint), verifies writability and required modes.
set -eu

APP_ROOT="${APP_ROOT:-/var/www/backend}"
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
    fail "public disk directory missing at ${PUBLIC_TARGET} (storage-init / volume mount required)"
fi

if [ ! -d "${PRIVATE_ROOT}" ]; then
    fail "private disk directory missing at ${PRIVATE_ROOT}"
fi

if [ ! -L "${PUBLIC_LINK}" ]; then
    fail "${PUBLIC_LINK} is missing or is not a symlink. Rebuild the API image so public/storage is created at build time."
fi

link_target="$(readlink "${PUBLIC_LINK}" || true)"
case "${link_target}" in
    "${PUBLIC_TARGET}"|../storage/app/public|/var/www/backend/storage/app/public)
        ;;
    *)
        fail "${PUBLIC_LINK} points to '${link_target}' (expected ${PUBLIC_TARGET} or ../storage/app/public)"
        ;;
esac

if [ ! -d "${PUBLIC_LINK}" ]; then
    fail "${PUBLIC_LINK} does not resolve to a directory (volume not mounted?)"
fi

assert_mode "${STORAGE_APP}" "751"
assert_mode "${PUBLIC_TARGET}" "755"

if [ -d "${PUBLIC_TARGET}/quotation-templates" ]; then
    assert_mode "${PUBLIC_TARGET}/quotation-templates" "755"
fi

# Private must not be world-readable, writable, or executable.
priv_world="$(find "${PRIVATE_ROOT}" \( -perm -0004 -o -perm -0001 -o -perm -0002 \) -print -quit || true)"
if [ -n "${priv_world}" ]; then
    fail "private path is world-accessible (must stay restricted): ${priv_world}"
fi

# Public directories must be exactly 755 (never 777).
bad_pub_dir="$(find "${PUBLIC_TARGET}" -type d ! -perm 755 -print -quit || true)"
if [ -n "${bad_pub_dir}" ]; then
    fail "public directory mode must be 755: ${bad_pub_dir} is $(mode_octal "${bad_pub_dir}")"
fi

# Public files must be exactly 644 (world-readable, not world-writable).
bad_pub_file="$(find "${PUBLIC_TARGET}" -type f ! -perm 644 -print -quit || true)"
if [ -n "${bad_pub_file}" ]; then
    fail "public file mode must be 644: ${bad_pub_file} is $(mode_octal "${bad_pub_file}")"
fi

uid="$(id -u)"
gid="$(id -g)"

probe_write() {
    dir="$1"
    label="$2"
    probe="${dir}/.alektra-write-check.$$"
    if ! touch "${probe}" 2>/dev/null; then
        fail "${label} is not writable by uid=${uid} gid=${gid} at ${dir}"
    fi
    case "${dir}" in
        "${PUBLIC_TARGET}"|"${PUBLIC_TARGET}"/*)
            chmod 644 "${probe}" 2>/dev/null || true
            ;;
    esac
    rm -f "${probe}"
}

mkdir -p "${PRIVATE_ROOT}/quotations" "${PUBLIC_TARGET}/quotation-templates" 2>/dev/null || true

# Keep public tree Nginx-readable after nested mkdir (www-data can chmod own dirs).
chmod 755 "${PUBLIC_TARGET}" 2>/dev/null || true
chmod 755 "${PUBLIC_TARGET}/quotation-templates" 2>/dev/null || true

probe_write "${PUBLIC_TARGET}" "storage/app/public"
probe_write "${PRIVATE_ROOT}" "storage/app/private"
probe_write "${STORAGE_APP}/documents" "storage/app/documents"
probe_write "${APP_ROOT}/storage/framework/cache/data" "storage/framework/cache"
probe_write "${APP_ROOT}/bootstrap/cache" "bootstrap/cache"

if [ "$(id -u)" -eq 0 ]; then
    chmod 751 "${STORAGE_APP}"
    find "${PUBLIC_TARGET}" -type d -exec chmod 755 {} +
    find "${PUBLIC_TARGET}" -type f -exec chmod 644 {} +
    chmod -R u=rwX,g=rX,o= "${PRIVATE_ROOT}"
fi

assert_mode "${STORAGE_APP}" "751"
assert_mode "${PUBLIC_TARGET}" "755"

if [ "$(id -u)" -eq 0 ]; then
    if ! command -v su-exec >/dev/null 2>&1; then
        fail "su-exec is required to probe Nginx UID ${NGINX_UID} access"
    fi

    probe="${PUBLIC_TARGET}/.nginx-read-probe"
    printf 'ok\n' > "${probe}"
    chown www-data:www-data "${probe}" 2>/dev/null || chown 82:82 "${probe}"
    chmod 644 "${probe}"

    if ! su-exec "${NGINX_UID}:${NGINX_GID}" sh -c "
        set -eu
        test -x '${STORAGE_APP}'
        test -r '${PUBLIC_TARGET}'
        test -x '${PUBLIC_TARGET}'
        test -r '${probe}'
        if test -r '${PRIVATE_ROOT}'; then
            echo 'private is readable by nginx' >&2
            exit 14
        fi
    "; then
        fail "Nginx UID ${NGINX_UID} cannot traverse/read public storage (storage/app must be 751, public 755/644)"
    fi

    info "OK symlink=${PUBLIC_LINK} -> ${link_target}; storage/app=751; nginx_uid=${NGINX_UID} read_ok; private=restricted"
else
    info "OK symlink=${PUBLIC_LINK} -> ${link_target}; storage/app=751; public=755/644; private=restricted; runtime uid=${uid}"
fi
