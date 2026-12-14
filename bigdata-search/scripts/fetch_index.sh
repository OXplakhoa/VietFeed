#!/usr/bin/env bash
# Copy job2-4 outputs of an index version from HDFS to a local dir (for verification).
#   scripts/fetch_index.sh <corpus> <version> <local_dir>
set -euo pipefail
C="$1"; V="$2"; OUT="$3"
for j in job2 job3 job4; do
  mkdir -p "$OUT/$j"
  docker exec vfsearch-namenode hdfs dfs -cat "/vf/$C/index/$V/$j/part-*" > "$OUT/$j/part-00000"
done
docker exec vfsearch-namenode hdfs dfs -cat "/vf/$C/index/$V/meta.json" > "$OUT/meta.json"
