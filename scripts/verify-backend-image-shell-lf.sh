#!/usr/bin/env bash
# Post-build: assert baked entrypoint scripts are LF-only and parse as shell.
set -Eeuo pipefail
IMAGE="${1:-}"
[[ -n "$IMAGE" ]] || { echo "usage: $0 <image-ref>" >&2; exit 2; }

docker image inspect "$IMAGE" >/dev/null

docker run --rm --entrypoint /bin/sh "$IMAGE" -c '
set -eu
for f in /usr/local/bin/alektra-entrypoint /usr/local/bin/alektra-validate-storage /usr/local/bin/alektra-init-storage-volume; do
  if grep -q "$(printf "\r")" "$f"; then
    echo "FATAL: CRLF in $f" >&2
    exit 1
  fi
  sh -n "$f"
  echo "OK $f lf=$(wc -l < "$f") bytes=$(wc -c < "$f")"
done
'
echo "IMAGE_SHELL_LF_OK image=$IMAGE"
