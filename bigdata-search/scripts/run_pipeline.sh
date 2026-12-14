#!/usr/bin/env bash
# Run the 4-job MapReduce chain on the cluster for one corpus.
#   scripts/run_pipeline.sh <corpus> [version] [reducers]
#     corpus   : HDFS /vf/<corpus>/raw must exist (scripts/hdfs_put.sh)
#     version  : default v<UTC timestamp>; output /vf/<corpus>/index/<version>/job{1..4}
#     reducers : reduce tasks for jobs 2-4 (default 2)
# Writes per-job wall time and counters to metrics/<corpus>_<version>.json
# and the same JSON to HDFS /vf/<corpus>/index/<version>/meta.json.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
NN=vfsearch-namenode

if [ ! -d /workspace/jobs ]; then          # on the host: re-run inside the master container
  exec docker exec -e VF_EXTRA_D="${VF_EXTRA_D:-}" -e HOST_UID="$(id -u)" -e HOST_GID="$(id -g)" $NN bash /workspace/scripts/run_pipeline.sh "$@"
fi

CORPUS="$1"; VERSION="${2:-v$(date -u +%Y%m%d%H%M%S)}"; R="${3:-2}"
IN="/vf/$CORPUS/raw"; BASE="/vf/$CORPUS/index/$VERSION"
J=/workspace/jobs; LOGDIR="/workspace/metrics/logs/${CORPUS}_${VERSION}"
mkdir -p "$LOGDIR" /workspace/metrics
FILES="$J/tokenizer.py,$J/job1_tokenize_mapper.py,$J/job2_tf_mapper.py,$J/job2_tf_reducer.py,$J/job3_index_reducer.py,$J/job4_docstats_mapper.py,$J/job4_docstats_reducer.py"
hdfs dfs -test -d "$IN" || { echo "missing $IN" >&2; exit 1; }
hdfs dfs -rm -r -f -skipTrash "$BASE" >/dev/null 2>&1 || true

# counter NAME LOG -> value of a counter line "NAME=value" from the streaming log
counter() { grep -E "^\s+$1=" "$2" | tail -1 | sed 's/.*=//' ; }

run() {   # run <n> <log-name> <streaming args...>
  local n="$1"; shift
  local log="$LOGDIR/job$n.log"
  local t0; t0=$(date +%s.%N)
  mapred streaming -D mapreduce.job.name="vf-$CORPUS-$VERSION-job$n" ${VF_EXTRA_D:-} "$@" > "$log" 2>&1 \
    || { tail -40 "$log" >&2; echo "job $n failed, log: $log" >&2; exit 1; }
  local t1; t1=$(date +%s.%N)
  eval "T$n=$(python3 -c "print(round($t1-$t0,2))")"
  echo "job $n done in $(eval echo \$T$n) s  ($(grep -o 'job_[0-9_]*' "$log" | head -1))"
}

echo "== $CORPUS $VERSION, reducers=$R, input $(hdfs dfs -du -s "$IN" | awk '{print $1}') bytes"
T_START=$(date +%s.%N)

run 1 -D mapreduce.job.reduces=0 -files "$FILES" \
  -mapper "python3 job1_tokenize_mapper.py" -input "$IN" -output "$BASE/job1"
N=$(counter DOCS "$LOGDIR/job1.log")
echo "   N = $N"

# Key = (term, doc_id) on BOTH sides of the combiner: without stream.num.reduce.output.key.fields=2 the
# combiner's output key collapses to `term`, a document split across two spills is no longer contiguous
# at the reducer, and (term, doc) is emitted twice (df counted twice). Found on corpus A, see PROGRESS.md.
run 2 -D mapreduce.job.reduces="$R" -D stream.num.map.output.key.fields=2 -D stream.num.reduce.output.key.fields=2 -files "$FILES" \
  -mapper "python3 job2_tf_mapper.py" -combiner "python3 job2_tf_reducer.py" \
  -reducer "python3 job2_tf_reducer.py" -input "$BASE/job1" -output "$BASE/job2"

run 3 -D mapreduce.job.reduces="$R" -files "$FILES" -cmdenv VF_N="$N" \
  -mapper cat -reducer "python3 job3_index_reducer.py" -input "$BASE/job2" -output "$BASE/job3"

run 4 -D mapreduce.job.reduces="$R" -files "$FILES" \
  -mapper "python3 job4_docstats_mapper.py" -reducer "python3 job4_docstats_reducer.py" \
  -input "$BASE/job3" -output "$BASE/job4"

T_END=$(date +%s.%N)
L1="$LOGDIR/job1.log"; L2="$LOGDIR/job2.log"; L3="$LOGDIR/job3.log"; L4="$LOGDIR/job4.log"
size() { hdfs dfs -du -s "$1" | awk '{print $1}'; }
METRICS="/workspace/metrics/${CORPUS}_${VERSION}.json"
python3 - "$METRICS" <<EOF
import json, sys
n, dl = int("$N"), int("$(counter DL_SUM "$L4")")
m = {
  "corpus": "$CORPUS", "version": "$VERSION", "reducers": $R,
  "hdfs_index_dir": "$BASE",
  "N": n, "empty_docs": int("$(counter EMPTY_DOCS "$L1")" or 0),
  "terms": int("$(counter TERMS "$L3")"), "dropped_pairs_df1": int("$(counter DROPPED_PAIRS_DF1 "$L3")"),
  "postings": int("$(counter POSTINGS "$L3")"), "dl_sum": dl, "avgdl": dl / n,
  "seconds": {"job1": $T1, "job2": $T2, "job3": $T3, "job4": $T4, "total": round($T_END - $T_START, 2)},
  "job2_combiner": {"map_output_records": int("$(counter 'Map output records' "$L2")"),
                    "combine_input_records": int("$(counter 'Combine input records' "$L2")"),
                    "combine_output_records": int("$(counter 'Combine output records' "$L2")"),
                    "reduce_input_records": int("$(counter 'Reduce input records' "$L2")")},
  "map_tasks": {"job1": int("$(counter 'Launched map tasks' "$L1")"), "job2": int("$(counter 'Launched map tasks' "$L2")"),
                "job3": int("$(counter 'Launched map tasks' "$L3")"), "job4": int("$(counter 'Launched map tasks' "$L4")")},
  "bytes": {"raw": int("$(size "$IN")"), "job1": int("$(size "$BASE/job1")"), "job2": int("$(size "$BASE/job2")"),
            "job3_index": int("$(size "$BASE/job3")"), "job4_docstats": int("$(size "$BASE/job4")")},
}
json.dump(m, open(sys.argv[1], "w"), indent=2)
print(json.dumps(m, indent=2))
EOF
hdfs dfs -put -f "$METRICS" "$BASE/meta.json"
chown -R "${HOST_UID:-1000}:${HOST_GID:-1000}" /workspace/metrics   # files written by root in the container
