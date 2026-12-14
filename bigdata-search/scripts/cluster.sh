#!/usr/bin/env bash
# Manage the vfsearch Hadoop cluster. Only ever touches Compose project "vfsearch".
#   scripts/cluster.sh build|up|down|status|ps|logs|shell|wordcount
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
ENV_FILE="$ROOT/.env"; [ -f "$ENV_FILE" ] || ENV_FILE="$ROOT/.env.example"
DC=(docker compose -p vfsearch --env-file "$ENV_FILE" -f "$ROOT/docker/docker-compose.yml")
NN=vfsearch-namenode
STREAMING=/opt/hadoop/share/hadoop/tools/lib/hadoop-streaming-'*'.jar

wait_ready() {
  echo "waiting for HDFS to leave safe mode and 2 DataNodes..."
  for _ in $(seq 1 90); do
    live=$(docker exec $NN hdfs dfsadmin -report -live 2>/dev/null | sed -n 's/^Live datanodes (\([0-9]*\)).*/\1/p' || true)
    if [ "${live:-0}" -ge 2 ] && docker exec $NN hdfs dfsadmin -safemode get 2>/dev/null | grep -q OFF; then
      echo "ready: $live live DataNodes"; return 0; fi
    sleep 2
  done
  echo "cluster not ready in time" >&2; return 1
}

case "${1:-}" in
  build) "${DC[@]}" build ;;
  up)    "${DC[@]}" up -d --build; wait_ready ;;
  down)  "${DC[@]}" down ;;          # keeps volumes (HDFS data)
  ps)    "${DC[@]}" ps ;;
  devmongo) "${DC[@]}" --profile dev up -d devmongo ;;   # test-only MongoDB on 127.0.0.1:27019
  logs)  shift; "${DC[@]}" logs --tail=100 "$@" ;;
  shell) docker exec -it $NN bash ;;
  status)
    docker exec $NN hdfs dfsadmin -report | grep -E '^(Configured Capacity|DFS Remaining|Live datanodes|Dead datanodes|Name:)'
    docker exec $NN yarn node -list 2>/dev/null ;;
  wordcount)
    # Smoke test: Hadoop Streaming wordcount with Python mapper/reducer.
    docker exec $NN bash -c "
      set -e
      hdfs dfs -rm -r -f -skipTrash /smoke >/dev/null
      hdfs dfs -mkdir -p /smoke/in
      hdfs dfs -put -f /workspace/tests/smoke/wordcount_input.txt /smoke/in/
      mapred streaming -D mapreduce.job.reduces=2 \
        -files /workspace/tests/smoke/wc_mapper.py,/workspace/tests/smoke/wc_reducer.py \
        -mapper 'python3 wc_mapper.py' -reducer 'python3 wc_reducer.py' \
        -input /smoke/in -output /smoke/out
      hdfs dfs -cat /smoke/out/part-* | sort -k2,2nr -k1,1 | head -20" ;;
  *) echo "usage: $0 build|up|down|ps|logs|shell|status|wordcount" >&2; exit 2 ;;
esac
