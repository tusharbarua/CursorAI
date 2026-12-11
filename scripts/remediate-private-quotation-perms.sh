#!/bin/sh
# Targeted permission-only remediation for world-accessible private issued quotation PDFs.
# Compatible with the currently deployed production image (no new Artisan required).
#
# Default: DRY-RUN (prints manifest only).
# Apply: REMEDIATE=1 ./scripts/remediate-private-quotation-perms.sh
#
# Never changes file contents, names, ownership, or paths.
set -eu

PRIVATE_ROOT="${PRIVATE_ROOT:-/var/www/backend/storage/app/private}"
ISSUED_DIR="${ISSUED_DIR:-${PRIVATE_ROOT}/quotations/1/issued}"
REMEDIATE="${REMEDIATE:-0}"
PROPOSED_MODE=640

if [ ! -d "${ISSUED_DIR}" ]; then
    echo "ERROR: issued directory missing: ${ISSUED_DIR}" >&2
    exit 1
fi

echo "mode=$([ "${REMEDIATE}" = "1" ] && echo REMEDIATE || echo DRY-RUN)"
echo "target=${ISSUED_DIR}"
echo "proposed_mode=${PROPOSED_MODE}"
echo "---"

count=0
changed=0
while IFS= read -r path; do
    [ -n "${path}" ] || continue
    # Any other-user rwx bit.
    case "$(find "${path}" \( -perm -0004 -o -perm -0002 -o -perm -0001 \) -print)" in
        '') continue ;;
    esac

    mode="$(stat -c '%a' "${path}" 2>/dev/null || stat -f '%OLp' "${path}")"
    uid="$(stat -c '%u' "${path}" 2>/dev/null || stat -f '%u' "${path}")"
    gid="$(stat -c '%g' "${path}" 2>/dev/null || stat -f '%g' "${path}")"
    size="$(stat -c '%s' "${path}" 2>/dev/null || stat -f '%z' "${path}")"
    sha="$(sha256sum "${path}" | awk '{print $1}')"
    rel="${path#${PRIVATE_ROOT}/}"

    echo "file mode=${mode} uid=${uid} gid=${gid} size=${size} sha256=${sha} proposed=${PROPOSED_MODE} reason=world-accessible-private-pdf path=${rel}"
    count=$((count + 1))

    if [ "${REMEDIATE}" = "1" ]; then
        chmod "${PROPOSED_MODE}" "${path}"
        new_sha="$(sha256sum "${path}" | awk '{print $1}')"
        if [ "${sha}" != "${new_sha}" ]; then
            echo "ERROR: checksum changed after chmod for ${rel}" >&2
            exit 2
        fi
        changed=$((changed + 1))
    fi
done <<EOF
$(find "${ISSUED_DIR}" -xdev -type f -name '*.pdf' \( -perm -0004 -o -perm -0002 -o -perm -0001 \) -print | sort)
EOF

echo "---"
echo "world_accessible_issued_pdfs=${count}"
echo "chmod_applied=${changed}"

if [ "${REMEDIATE}" != "1" ]; then
    echo "No changes applied. Re-run with REMEDIATE=1 after explicit approval."
fi
