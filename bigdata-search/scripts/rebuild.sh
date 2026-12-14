#!/usr/bin/env bash
# Batch update: re-run the whole flow, load a NEW version, then switch the pointer.
# The old version stays in MongoDB (rollback: scripts/load_index.py <corpus> --switch-to <old>).
# Search keeps serving the old version until the switch.
#   scripts/rebuild.sh vietfeed            # re-export from VietFeed MongoDB first
#   scripts/rebuild.sh kaggle              # re-use data/raw/kaggle/kaggle_raw.jsonl
# Env: REDUCERS (default 2). Mongo settings come from .env.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; cd "$ROOT"
[ -f .env ] && { set -a; . ./.env; set +a; }
CORPUS="$1"; VERSION="v$(date -u +%Y%m%d%H%M%S)"; R="${REDUCERS:-2}"
T0=$(date +%s)
case "$CORPUS" in
  vietfeed) data/export_vietfeed.sh; RAW=data/raw/vietfeed/vietfeed_export.jsonl ;;
  kaggle)   RAW=data/raw/kaggle/kaggle_raw.jsonl ;;
  *) echo "unknown corpus $CORPUS" >&2; exit 2 ;;
esac
python3 -I data/normalize.py --corpus "$CORPUS" --input "$RAW" --out-dir "data/work/$CORPUS" >/dev/null
scripts/hdfs_put.sh "$CORPUS" "data/work/$CORPUS/$CORPUS.jsonl" >/dev/null
scripts/run_pipeline.sh "$CORPUS" "$VERSION" "$R"
.venv/bin/python scripts/load_index.py "$CORPUS" "$VERSION" --corpus-jsonl "data/work/$CORPUS/$CORPUS.jsonl" --switch
echo "rebuild $CORPUS -> $VERSION done in $(( $(date +%s) - T0 )) s"
