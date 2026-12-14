#!/usr/bin/env bash
# Run the 4-job chain locally with pipes: cat | mapper | sort | reducer.
#   scripts/run_local.sh <corpus.jsonl> <out_dir>
# Writes out_dir/job{1..4}/part-00000 (same layout as HDFS output) and meta.json.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; J="$ROOT/jobs"
IN="$(realpath "$1")"; mkdir -p "$2"; OUT="$(realpath "$2")"; export LC_ALL=C
mkdir -p "$OUT"/job{1,2,3,4}
cd "$J"   # mappers import tokenizer.py from the working directory, as on the cluster
T0=$(date +%s.%N)
python3 job1_tokenize_mapper.py < "$IN" > "$OUT/job1/part-00000" 2> "$OUT/job1.counters"
N=$(wc -l < "$OUT/job1/part-00000")
python3 job2_tf_mapper.py < "$OUT/job1/part-00000" | sort -t$'\t' -k1,1 -k2,2 \
  | python3 job2_tf_reducer.py | sort -t$'\t' -k1,1 -k2,2 | python3 job2_tf_reducer.py > "$OUT/job2/part-00000"
sort -t$'\t' -k1,1 "$OUT/job2/part-00000" | VF_N=$N python3 job3_index_reducer.py > "$OUT/job3/part-00000" 2> "$OUT/job3.counters"
python3 job4_docstats_mapper.py < "$OUT/job3/part-00000" | sort -t$'\t' -k1,1 \
  | python3 job4_docstats_reducer.py > "$OUT/job4/part-00000" 2> "$OUT/job4.counters"
T1=$(date +%s.%N)
DL=$(sed -n 's/.*DL_SUM,//p' "$OUT/job4.counters")
POSTINGS=$(sed -n 's/.*POSTINGS,//p' "$OUT/job3.counters")
python3 -c "import json,sys; n,dl,terms,postings=int(sys.argv[1]),int(sys.argv[2]),int(sys.argv[3]),int(sys.argv[4]); secs=round(max(0.0,float(sys.argv[6])-float(sys.argv[5])),2); print(json.dumps({'N':n,'dl_sum':dl,'avgdl':(dl/n if n else 0.0),'terms':terms,'postings':postings,'seconds':secs}))" \
  "$N" "${DL:-0}" "$(wc -l < "$OUT/job3/part-00000")" "${POSTINGS:-0}" "$T0" "$T1" | tee "$OUT/meta.json"
