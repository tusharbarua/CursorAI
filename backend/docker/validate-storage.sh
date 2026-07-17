#!/bin/sh
# Validate persistent Laravel storage mounts and the public/storage symlink.
# Intended to run as the non-root PHP runtime user (www-data).
set -eu

APP_ROOT="${APP_ROOT:-/var/www/backend}"
STORAGE_APP="${APP_ROOT}/storage/app"
PUBLIC_LINK="${APP_ROOT}/public/storage"
PUBLIC_TARGET="${STORAGE_APP}/public"
PRIVATE_ROOT="${STORAGE_APP}/private"

fail() {
    echo "[alektra-storage] ERROR: $*" >&2
    exit 1
}

info() {
    echo "[alektra-storage] $*"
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

uid="$(id -u)"
gid="$(id -g)"

probe_write() {
    dir="$1"
    label="$2"
    probe="${dir}/.alektra-write-check.$$"
    if ! touch "${probe}" 2>/dev/null; then
        fail "${label} is not writable by uid=${uid} gid=${gid} at ${dir}"
    fi
    rm -f "${probe}"
}

probe_write "${PUBLIC_TARGET}" "storage/app/public"
probe_write "${PRIVATE_ROOT}" "storage/app/private"
probe_write "${STORAGE_APP}/documents" "storage/app/documents"
probe_write "${APP_ROOT}/storage/framework/cache/data" "storage/framework/cache"
probe_write "${APP_ROOT}/bootstrap/cache" "bootstrap/cache"

# Issued quotation PDFs live on the local disk under private/quotations.
mkdir -p "${PRIVATE_ROOT}/quotations" "${PUBLIC_TARGET}/quotation-templates" 2>/dev/null || true

info "OK symlink=${PUBLIC_LINK} -> ${link_target}; persistent mount=${STORAGE_APP}; runtime uid=${uid}"
