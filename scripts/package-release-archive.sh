#!/usr/bin/env bash
# Build a release source archive from committed Git blobs with LF preserved.
# Never rely on the working tree or default Windows autocrlf checkout conversion.
set -Eeuo pipefail
umask 077

SHA="${1:-}"
OUT_DIR="${2:-}"
if [[ -z "$SHA" || -z "$OUT_DIR" ]]; then
  echo "usage: $0 <git-sha> <output-dir>" >&2
  exit 2
fi

ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"
FULL_SHA="$(git rev-parse "$SHA")"
mkdir -p "$OUT_DIR"
ARCHIVE="${OUT_DIR}/CursorAI-${FULL_SHA}.tar.gz"
PREFIX="CursorAI-${FULL_SHA}/"

# Force blob bytes into the archive (no CRLF smudge).
git -c core.autocrlf=false -c core.eol=lf archive \
  --format=tar.gz \
  --prefix="$PREFIX" \
  -o "$ARCHIVE" \
  "$FULL_SHA"

verify_member() {
  local rel="$1"
  local expected
  expected="$(git cat-file blob "${FULL_SHA}:${rel}" | sha256sum | awk '{print $1}')"
  local actual
  actual="$(tar -xOzf "$ARCHIVE" "${PREFIX}${rel}" | sha256sum | awk '{print $1}')"
  local crlf
  crlf="$(tar -xOzf "$ARCHIVE" "${PREFIX}${rel}" | tr -cd '\r' | wc -c | tr -d ' ')"
  if [[ "$actual" != "$expected" ]]; then
    echo "FATAL: archive member ${rel} sha256 mismatch blob=${expected} archive=${actual}" >&2
    exit 1
  fi
  if [[ "$crlf" != "0" ]]; then
    echo "FATAL: archive member ${rel} contains CR bytes count=${crlf}" >&2
    exit 1
  fi
  echo "OK ${rel} sha256=${actual} crlf=0"
}

verify_member backend/docker/entrypoint.sh
verify_member backend/docker/init-storage-volume.sh
verify_member backend/docker/validate-storage.sh

sha256sum "$ARCHIVE" | tee "${OUT_DIR}/CursorAI-${FULL_SHA}.tar.gz.sha256"
echo "ARCHIVE_OK path=${ARCHIVE}"
