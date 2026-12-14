#!/usr/bin/env bash
# Export kho B (VietFeed) to JSONL, read-only. Runs mongosh inside the VietFeed
# Mongo container so credentials stay in that container's env (never printed).
#   data/export_vietfeed.sh [out.jsonl]
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
C="${VIETFEED_MONGO_CONTAINER:-vietfeed-mongo}"
OUT="${1:-$ROOT/data/raw/vietfeed/vietfeed_export.jsonl}"
mkdir -p "$(dirname "$OUT")"
docker exec "$C" bash -c 'mongosh --quiet -u "$MONGO_INITDB_ROOT_USERNAME" -p "$MONGO_INITDB_ROOT_PASSWORD" \
  --authenticationDatabase admin "${MONGO_DB:-$MONGO_INITDB_DATABASE}" --eval "$1"' _ "$(cat "$ROOT/data/export_vietfeed.js")" > "$OUT.tmp"
grep -v '_export_meta' "$OUT.tmp" > "$OUT" || true
sed -n '/_export_meta/,$p' "$OUT.tmp" > "${OUT%.jsonl}.meta.txt"; rm "$OUT.tmp"
echo "wrote $(wc -l < "$OUT") lines to $OUT"; cat "${OUT%.jsonl}.meta.txt"
