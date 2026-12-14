#!/usr/bin/env bash
# Index build benchmark on corpus A (Kaggle):
#   * 10 %, 25 %, 50 % of the documents (first lines of the normalised file) with 2 reducers
#   * 100 % with 1, 2 and 4 reducers; the three indexes must be identical (canonical md5 of Job 3 + Job 4)
# Each run writes metrics/kaggle-pNN_<version>.json via run_pipeline.sh; a summary goes to metrics/build_bench.json.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; cd "$ROOT"
SRC=data/work/kaggle/kaggle.jsonl; TOTAL=$(wc -l < "$SRC")
mkdir -p data/work/bench
runs=()
for p in 10 25 50; do
  n=$(( TOTAL * p / 100 )); f=data/work/bench/kaggle-p$p.jsonl
  head -n "$n" "$SRC" > "$f"
  scripts/hdfs_put.sh "kaggle-p$p" "$f" >/dev/null
  scripts/run_pipeline.sh "kaggle-p$p" "bench-r2" 2 | grep -E '^(==|job)'
  runs+=("metrics/kaggle-p${p}_bench-r2.json")
done
for r in 1 2 4; do
  scripts/run_pipeline.sh kaggle "bench-r$r" "$r" | grep -E '^(==|job)'
  runs+=("metrics/kaggle_bench-r$r.json")
done
# Same input, different reducer counts -> the index content must not change (sorted, so part split is irrelevant).
# Job 3: posting order inside a line follows shuffle order, so postings are sorted before hashing.
SORT_POSTINGS='python3 -c "
import sys
for l in sys.stdin:
    t, df, idf, p = l.rstrip(\"\n\").split(\"\t\")
    print(t, df, idf, \",\".join(sorted(p.split(\",\"))), sep=\"\t\")
"'
canon() {
  local f=cat; [ "$2" = job3 ] && f="$SORT_POSTINGS"
  docker exec vfsearch-namenode bash -c "hdfs dfs -cat /vf/kaggle/index/$1/$2/part-* | $f | LC_ALL=C sort | md5sum | cut -d' ' -f1"
}
md5s="{"
for r in 1 2 4; do md5s+="\"bench-r$r\": {\"job3\": \"$(canon bench-r$r job3)\", \"job4\": \"$(canon bench-r$r job4)\"},"; done
md5s="${md5s%,}}"
python3 - "$md5s" "${runs[@]}" <<'PY'
import json, sys
md5 = json.loads(sys.argv[1])
rows = []
for p in sys.argv[2:]:
    m = json.load(open(p))
    r = {k: m[k] for k in ("corpus", "version", "reducers", "N", "terms", "postings", "seconds", "bytes")}
    if m["corpus"] == "kaggle":
        r["canonical_md5"] = md5[m["version"]]
    rows.append(r)
same = len({json.dumps(v, sort_keys=True) for v in md5.values()}) == 1
json.dump({"runs": rows, "identical_index_across_reducers": same}, open("metrics/build_bench.json", "w"), indent=2)
print("identical index across 1/2/4 reducers:", same)
for r in rows:
    print(r["corpus"], r["reducers"], r["N"], r["seconds"]["total"], r["bytes"]["job3_index"])
PY
