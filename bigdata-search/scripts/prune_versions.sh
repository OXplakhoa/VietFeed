#!/usr/bin/env bash
# Prune old index versions from MongoDB and/or HDFS.
#   scripts/prune_versions.sh <corpus> [--keep 3] [--dry-run] [--include-scratch] [--hdfs-only|--mongo-only] [--protect VERSION]
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
if [ -f .env ]; then
  set -a
  . ./.env
  set +a
fi
exec .venv/bin/python scripts/prune_versions.py "$@"
