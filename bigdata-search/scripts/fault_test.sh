#!/usr/bin/env bash
# Fault-tolerance test: while the job chain runs on corpus A, stop one worker
# container (DataNode + NodeManager). The chain must still finish and its index
# must equal a normal run's index (postings compared order-independently).
#   scripts/fault_test.sh [baseline_version] [stop_after_seconds_into_job2]
# Writes metrics/fault_tolerance.json and metrics/logs/fault_<version>/.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; cd "$ROOT"
BASE_VER="${1:-v20261203114540}"; DELAY="${2:-40}"; VICTIM=vfsearch-datanode2
VER="fault-$(date -u +%Y%m%d%H%M%S)"; LOG=metrics/logs/fault_$VER; mkdir -p "$LOG"
NN=vfsearch-namenode

echo "== baseline $BASE_VER, fault run $VER, will stop $VICTIM ${DELAY}s into job 2"
scripts/run_pipeline.sh kaggle "$VER" 2 > "$LOG/pipeline.out" 2>&1 &
PIPE=$!
until grep -q '^job 1 done' "$LOG/pipeline.out" 2>/dev/null; do
  kill -0 $PIPE 2>/dev/null || { cat "$LOG/pipeline.out"; exit 1; }; sleep 2
done
sleep "$DELAY"
STOP_AT=$(date -u +%FT%TZ)
docker stop "$VICTIM" >/dev/null && echo "stopped $VICTIM at $STOP_AT"
docker exec $NN hdfs dfsadmin -report -dead 2>/dev/null | grep -E 'Dead datanodes' > "$LOG/dead_after_stop.txt" || true
set +e; wait $PIPE; RC=$?; set -e
END_AT=$(date -u +%FT%TZ)
docker exec $NN hdfs dfsadmin -report 2>/dev/null | grep -E '^(Live|Dead) datanodes' > "$LOG/datanodes_at_end.txt" || true
docker exec $NN yarn node -list -all 2>/dev/null > "$LOG/yarn_nodes_at_end.txt" || true
# ApplicationMaster attempts of every job in the chain (a FAILED attempt = AM lost with the node, YARN restarted it).
for app in $(grep -ho 'job_[0-9_]*' metrics/logs/kaggle_$VER/job*.log | sort -u | sed 's/^job_/application_/'); do
  docker exec $NN yarn applicationattempt -list "$app" 2>/dev/null | grep appattempt_ || true
done > "$LOG/am_attempts.txt"
docker start "$VICTIM" >/dev/null && echo "restarted $VICTIM"
cat "$LOG/pipeline.out" | grep -E '^(==|job)'

# Compare indexes: each line "term df idf postings" with postings sorted -> md5.
canon='python3 -c "
import sys
for l in sys.stdin:
    t, df, idf, p = l.rstrip(\"\n\").split(\"\t\")
    print(t, df, idf, \",\".join(sorted(p.split(\",\"))), sep=\"\t\")
" | LC_ALL=C sort | md5sum | cut -d" " -f1'
H_BASE=$(docker exec $NN bash -c "hdfs dfs -cat /vf/kaggle/index/$BASE_VER/job3/part-* | $canon")
H_FAULT=$([ $RC -eq 0 ] && docker exec $NN bash -c "hdfs dfs -cat /vf/kaggle/index/$VER/job3/part-* | $canon" || echo none)
D_BASE=$(docker exec $NN bash -c "hdfs dfs -cat /vf/kaggle/index/$BASE_VER/job4/part-* | LC_ALL=C sort | md5sum | cut -d' ' -f1")
D_FAULT=$([ $RC -eq 0 ] && docker exec $NN bash -c "hdfs dfs -cat /vf/kaggle/index/$VER/job4/part-* | LC_ALL=C sort | md5sum | cut -d' ' -f1" || echo none)
# Failed/killed task attempts reported by the job that was running when the node stopped.
grep -hE 'Task Id : attempt_.*Status : (FAILED|KILLED)|failed with state|Killed map tasks|Killed reduce tasks|Failed map tasks|Failed reduce tasks|Launched map tasks|Launched reduce tasks' metrics/logs/kaggle_$VER/job*.log > "$LOG/task_failures.txt" || true

python3 - "$BASE_VER" "$VER" "$RC" "$STOP_AT" "$END_AT" "$H_BASE" "$H_FAULT" "$D_BASE" "$D_FAULT" "$DELAY" <<'PY'
import json, sys, os
base_v, ver, rc, stop_at, end_at, hb, hf, db, df, delay = sys.argv[1:]
base = json.load(open(f"metrics/kaggle_{base_v}.json"))
fault = json.load(open(f"metrics/kaggle_{ver}.json")) if rc == "0" and os.path.exists(f"metrics/kaggle_{ver}.json") else None
log = f"metrics/logs/fault_{ver}"
am = [l.split()[:2] for l in open(f"{log}/am_attempts.txt")] if os.path.exists(f"{log}/am_attempts.txt") else []
res = {"am_attempts": am, "baseline_version": base_v, "fault_version": ver, "stopped_container": "vfsearch-datanode2 (DataNode + NodeManager)",
       "stopped_seconds_into_job2": int(delay), "stopped_at_utc": stop_at, "finished_at_utc": end_at,
       "chain_exit_code": int(rc), "completed": rc == "0",
       "index_job3_identical": hb == hf, "docstats_job4_identical": db == df,
       "md5_job3": {"baseline": hb, "fault": hf}, "md5_job4": {"baseline": db, "fault": df},
       "seconds_baseline": base["seconds"], "seconds_fault": fault["seconds"] if fault else None,
       "extra_seconds_total": round(fault["seconds"]["total"] - base["seconds"]["total"], 2) if fault else None,
       "N": {"baseline": base["N"], "fault": fault["N"] if fault else None},
       "terms": {"baseline": base["terms"], "fault": fault["terms"] if fault else None},
       "task_events": open(f"{log}/task_failures.txt").read().splitlines()[:60],
       "datanodes_at_end": open(f"{log}/datanodes_at_end.txt").read().splitlines()}
json.dump(res, open("metrics/fault_tolerance.json", "w"), indent=2)
print(json.dumps({k: res[k] for k in ("completed", "index_job3_identical", "docstats_job4_identical", "seconds_fault", "extra_seconds_total")}, indent=1))
PY
