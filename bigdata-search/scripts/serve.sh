#!/usr/bin/env bash
# Start/stop the search service in the background (pidfile run/service.pid).
#   scripts/serve.sh start|stop|restart|status
# Reads .env (MONGO_*, SEARCH_*), so Mongo settings are never hard-coded.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; cd "$ROOT"
PID=run/service.pid; LOG=run/service.log; mkdir -p run
[ -f .env ] && { set -a; . ./.env; set +a; }
HOST="${SEARCH_HOST:-127.0.0.1}"; PORT="${SEARCH_PORT:-8090}"
running() { [ -f $PID ] && kill -0 "$(cat $PID)" 2>/dev/null; }
start() {
  running && { echo "already running (pid $(cat $PID))"; return; }
  setsid .venv/bin/uvicorn service.app:app --host "$HOST" --port "$PORT" > $LOG 2>&1 & echo $! > $PID
  for _ in $(seq 1 60); do
    curl -sf "http://$HOST:$PORT/health" >/dev/null 2>&1 && { curl -s "http://$HOST:$PORT/health"; echo; return; }
    sleep 1
  done
  echo "service did not become healthy, see $LOG" >&2; return 1
}
stop() { running && kill "$(cat $PID)" && echo stopped; rm -f $PID; }
case "${1:-}" in
  start) start ;; stop) stop ;; restart) stop || true; sleep 1; start ;;
  status) running && curl -s "http://$HOST:$PORT/health" || echo "not running" ;;
  *) echo "usage: $0 start|stop|restart|status" >&2; exit 2 ;;
esac
