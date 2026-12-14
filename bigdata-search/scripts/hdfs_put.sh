#!/usr/bin/env bash
# Upload a normalised corpus to HDFS /vf/<corpus>/raw (one large file, replication 2).
#   scripts/hdfs_put.sh <corpus> <local .jsonl under repo>
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
CORPUS="$1"; SRC="$(realpath "$2")"; REL="${SRC#$ROOT/}"
[ "$REL" != "$SRC" ] || { echo "file must be inside the repo (mounted at /workspace)" >&2; exit 1; }
docker exec vfsearch-namenode bash -c "
  set -e
  hdfs dfs -mkdir -p /vf/$CORPUS/raw
  hdfs dfs -put -f /workspace/$REL /vf/$CORPUS/raw/$CORPUS.jsonl
  hdfs dfs -ls -h /vf/$CORPUS/raw
  hdfs fsck /vf/$CORPUS/raw -files -blocks | grep -E 'Total blocks|replicated|Average block replication|Status'"
