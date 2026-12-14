#!/usr/bin/env bash
# Production batch rebuild without Hadoop:
#   export -> normalize -> run_local -> load (--from-dir --switch) -> prune -> local cleanup
#   scripts/rebuild_local.sh vietfeed
# Env (from .env): MONGO_*, EXPORT_DB, MIN_DOCS (default 500).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
[ -f .env ] && { set -a; . ./.env; set +a; }

CORPUS="${1:-}"
if [ "$CORPUS" != "vietfeed" ]; then
  echo "usage: $0 vietfeed" >&2
  exit 2
fi

mkdir -p run
exec 9>run/rebuild.lock
if ! flock -n 9; then
  echo "rebuild already running (run/rebuild.lock); skipping"
  exit 0
fi

if [ -x .venv/bin/python ]; then
  PY=".venv/bin/python"
else
  PY="python3"
fi

MIN_DOCS="${MIN_DOCS:-500}"
VERSION="v$(date -u +%Y%m%d%H%M%S)"
RAW="data/raw/$CORPUS/${CORPUS}_export.jsonl"
WORK_DIR="data/work/$CORPUS"
CLEAN="$WORK_DIR/$CORPUS.jsonl"
INDEX_BASE="$WORK_DIR/index"
INDEX_DIR="$INDEX_BASE/$VERSION"

now() { date +%s.%N; }
elapsed() { python3 -c "import sys; print(round(max(0.0, float(sys.argv[2]) - float(sys.argv[1])), 2))" "$1" "$2"; }

T_TOTAL_START=$(now)

# 1. Export active articles from read-only production DB
t0=$(now)
"$PY" -I data/export_vietfeed.py "$RAW" >&2
t1=$(now); S_EXPORT=$(elapsed "$t0" "$t1")

EXPORT_DOCS=$(wc -l < "$RAW" | tr -d '[:space:]')
if [ "$EXPORT_DOCS" -lt "$MIN_DOCS" ]; then
  echo "abort: exported $EXPORT_DOCS lines (< MIN_DOCS=$MIN_DOCS); current index untouched" >&2
  exit 1
fi

# 2. Normalize corpus
t0=$(now)
python3 -I data/normalize.py --corpus "$CORPUS" --input "$RAW" --out-dir "$WORK_DIR" >/dev/null
t1=$(now); S_NORMALIZE=$(elapsed "$t0" "$t1")

# 3. Build inverted index locally (4-job pipe chain, no Hadoop)
t0=$(now)
scripts/run_local.sh "$CLEAN" "$INDEX_DIR" >&2
t1=$(now); S_INDEX=$(elapsed "$t0" "$t1")

# 4. Record previous live version (for rollback), then load and atomically switch
PREV_VERSION="$("$PY" -c '
import os, sys
sys.path.insert(0, os.path.abspath("service"))
from store import CURRENT, get_db
doc = get_db()[CURRENT].find_one({"_id": sys.argv[1]})
print(doc.get("version") or "" if doc else "")
' "$CORPUS")"

t0=$(now)
"$PY" scripts/load_index.py "$CORPUS" "$VERSION" --from-dir "$INDEX_DIR" --corpus-jsonl "$CLEAN" --switch >&2
t1=$(now); S_LOAD=$(elapsed "$t0" "$t1")

# 5. Prune old MongoDB versions (never calls docker/HDFS)
t0=$(now)
scripts/prune_versions.sh "$CORPUS" --keep 3 --mongo-only >&2
t1=$(now); S_PRUNE=$(elapsed "$t0" "$t1")

# 6. Delete local index directories except the 2 newest (always keeping current)
t0=$(now)
"$PY" -c '
import os, shutil, sys
base, cur = sys.argv[1], sys.argv[2]
if not os.path.isdir(base):
    sys.exit(0)
dirs = sorted(
    (d for d in os.listdir(base) if d.startswith("v") and os.path.isdir(os.path.join(base, d))),
    reverse=True,
)
keep = set(dirs[:2]) | {cur}
for d in dirs:
    if d not in keep:
        shutil.rmtree(os.path.join(base, d))
' "$INDEX_BASE" "$VERSION"
t1=$(now); S_CLEANUP=$(elapsed "$t0" "$t1")

T_TOTAL_END=$(now)
S_TOTAL=$(elapsed "$T_TOTAL_START" "$T_TOTAL_END")

"$PY" -c '
import json, sys
meta = json.load(open(sys.argv[1], encoding="utf-8"))
prev = sys.argv[4] or None
print(json.dumps({
    "corpus": sys.argv[2],
    "version": sys.argv[3],
    "previous_version": prev,
    "docs": meta["N"],
    "terms": meta["terms"],
    "seconds": {
        "export": float(sys.argv[5]),
        "normalize": float(sys.argv[6]),
        "index": float(sys.argv[7]),
        "load": float(sys.argv[8]),
        "prune": float(sys.argv[9]),
        "cleanup": float(sys.argv[10]),
        "total": float(sys.argv[11]),
    },
}))
' "$INDEX_DIR/meta.json" "$CORPUS" "$VERSION" "$PREV_VERSION" \
  "$S_EXPORT" "$S_NORMALIZE" "$S_INDEX" "$S_LOAD" "$S_PRUNE" "$S_CLEANUP" "$S_TOTAL"
