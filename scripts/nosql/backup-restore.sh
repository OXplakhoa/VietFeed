#!/usr/bin/env bash
# Backup → delete → restore → count again, for each store (report section 5.6).
# LOCAL dev stack only (docker-compose.yml containers), never production.
#   scripts/nosql/backup-restore.sh mongo|cassandra|neo4j|redis|all
# Backups land outside the repo in ~/backups/vietfeed-dev/<timestamp>/.
# Credentials never appear on the command line or in output: Mongo reads them from the
# container's own environment; Redis reads REDISCLI_AUTH from your shell; the Neo4j drill
# uses a throwaway instance with a random password.
set -euo pipefail
cd "$(dirname "$0")"

STAMP=$(date +%Y%m%d-%H%M%S)
OUT="$HOME/backups/vietfeed-dev/$STAMP"
mkdir -p "$OUT"
say() { printf '\n==> %s\n' "$*"; }

mongosh_eval() {
  docker exec vietfeed-mongo sh -c 'mongosh --quiet -u "$MONGO_INITDB_ROOT_USERNAME" -p "$MONGO_INITDB_ROOT_PASSWORD" --authenticationDatabase admin --eval "$1"' _ "$1"
}

# MongoDB: full mongodump of `vietfeed`; the delete/restore drill runs on a copy
# (`vietfeed_restore`), so the dev database itself is never dropped.
mongo() {
  say "MongoDB: mongodump vietfeed -> $OUT/mongo-vietfeed.archive.gz"
  docker exec vietfeed-mongo sh -c 'mongodump --quiet -u "$MONGO_INITDB_ROOT_USERNAME" -p "$MONGO_INITDB_ROOT_PASSWORD" --authenticationDatabase admin --db vietfeed --archive --gzip' > "$OUT/mongo-vietfeed.archive.gz"
  ls -lh "$OUT/mongo-vietfeed.archive.gz" | awk '{print "    size", $5}'
  restore() {
    docker exec -i vietfeed-mongo sh -c 'mongorestore --quiet -u "$MONGO_INITDB_ROOT_USERNAME" -p "$MONGO_INITDB_ROOT_PASSWORD" --authenticationDatabase admin --archive --gzip --nsInclude "vietfeed.$1" --nsFrom "vietfeed.$1" --nsTo "vietfeed_restore.$1" --drop' _ "$1" < "$OUT/mongo-vietfeed.archive.gz"
  }
  count='const s=db.getSiblingDB("vietfeed"), r=db.getSiblingDB("vietfeed_restore"); for (const c of ["articles","users","sources","categories","bookmarks","comments"]) print(c.padEnd(12), "source", String(s[c].countDocuments()).padStart(6), " restored", String(r[c].countDocuments()).padStart(6));'
  say "MongoDB: restore every collection into vietfeed_restore"
  restore '*'
  mongosh_eval "$count"
  say "MongoDB: delete vietfeed_restore.articles"
  mongosh_eval 'db.getSiblingDB("vietfeed_restore").articles.drop(); print("articles after drop:", db.getSiblingDB("vietfeed_restore").articles.countDocuments())'
  say "MongoDB: restore only articles from the same archive, count again"
  restore 'articles'
  mongosh_eval "$count"
  say "MongoDB: mongoexport categories (JSON) -> $OUT/mongo-categories.json"
  docker exec vietfeed-mongo sh -c 'mongoexport --quiet -u "$MONGO_INITDB_ROOT_USERNAME" -p "$MONGO_INITDB_ROOT_PASSWORD" --authenticationDatabase admin --db vietfeed --collection categories' > "$OUT/mongo-categories.json"
  ls -lh "$OUT/mongo-categories.json" | awk '{print "    size", $5}'
  say "MongoDB: mongoimport JSON into vietfeed_restore.categories_import and verify counts"
  docker exec -i vietfeed-mongo sh -c 'mongoimport --quiet -u "$MONGO_INITDB_ROOT_USERNAME" -p "$MONGO_INITDB_ROOT_PASSWORD" --authenticationDatabase admin --db vietfeed_restore --collection categories_import --drop' < "$OUT/mongo-categories.json"
  mongosh_eval 'const s=db.getSiblingDB("vietfeed").categories.countDocuments(), r=db.getSiblingDB("vietfeed_restore").categories_import.countDocuments(); print("categories source:", s, "imported:", r); db.getSiblingDB("vietfeed_restore").categories_import.drop();'
}

cql() { docker exec -i vietfeed-cassandra cqlsh "$@"; }

# Cassandra: nodetool snapshot of the keyspace (hard links, instant) plus a CSV export
# with COPY TO; the drill truncates the report scratch table and reloads it with COPY FROM.
cassandra() {
  say "Cassandra: nodetool snapshot -t report-$STAMP vietfeed"
  docker exec vietfeed-cassandra nodetool snapshot -t "report-$STAMP" vietfeed | tail -1
  docker exec vietfeed-cassandra nodetool listsnapshots | grep -c "report-$STAMP" | sed 's/^/    snapshot rows: /'
  cql -e "CREATE TABLE IF NOT EXISTS vietfeed.report_demo_events (story_id uuid, occurred_at timestamp, event_id uuid, type text, PRIMARY KEY ((story_id), occurred_at, event_id)) WITH CLUSTERING ORDER BY (occurred_at DESC, event_id ASC)"
  for i in 1 2 3 4 5; do
    cql -e "INSERT INTO vietfeed.report_demo_events (story_id, occurred_at, event_id, type) VALUES (11111111-1111-1111-1111-111111111111, '2026-12-1$i 08:00:00+0000', uuid(), 'backup-demo')"
  done
  total() { cql -e "SELECT count(*) FROM vietfeed.report_demo_events" | awk 'NR==4 {print "    rows:", $1}'; }
  say "Cassandra: COPY TO csv (backup of report_demo_events)"
  cql -e "COPY vietfeed.report_demo_events TO '/tmp/report_demo_events.csv' WITH HEADER = true" | tail -1
  docker cp vietfeed-cassandra:/tmp/report_demo_events.csv "$OUT/cassandra-report_demo_events.csv"
  total
  say "Cassandra: TRUNCATE"
  cql -e "TRUNCATE vietfeed.report_demo_events"
  total
  say "Cassandra: COPY FROM csv, count again"
  cql -e "COPY vietfeed.report_demo_events FROM '/tmp/report_demo_events.csv' WITH HEADER = true" | tail -1
  total
}

# Neo4j Community has no online backup: `neo4j-admin database dump/load` need the database
# offline. The dev Neo4j is shared with the running demo, so the drill uses a throwaway
# Neo4j container (same image, its own volume): seed nodes, stop, dump, delete, load, count.
neo4j() {
  local image name=vietfeed-neo4j-drill vol=vietfeed-neo4j-drill-data pass
  image=$(docker inspect vietfeed-neo4j --format '{{.Config.Image}}')
  pass="drill-$(date +%s%N | sha256sum | cut -c1-16)"
  cleanup() { docker rm -f vietfeed-neo4j-drill >/dev/null 2>&1 || true; docker volume rm vietfeed-neo4j-drill-data >/dev/null 2>&1 || true; }
  cleanup
  trap cleanup EXIT
  chmod a+rwx "$OUT"  # the image runs neo4j-admin as uid 7474
  up() {
    docker run -d --name "$name" -e NEO4J_AUTH="neo4j/$pass" -v "$vol:/data" "$image" >/dev/null
    for _ in $(seq 1 90); do docker exec "$name" cypher-shell -u neo4j -p "$pass" 'RETURN 1' >/dev/null 2>&1 && return; sleep 2; done
    echo 'drill neo4j did not start' >&2; cleanup; exit 1
  }
  q() { docker exec "$name" cypher-shell -u neo4j -p "$pass" --format plain "$1"; }
  offline() { docker stop -t 120 "$name" >/dev/null; docker run --rm -v "$vol:/data" -v "$OUT:/backups" "$image" neo4j-admin database "$@" 2>&1 | grep -v -E "^(Files:|[0-9-]+ [0-9:.+]+ INFO)"; docker start "$name" >/dev/null; for _ in $(seq 1 90); do q 'RETURN 1' >/dev/null 2>&1 && return; sleep 2; done; }
  counts='MATCH (n) RETURN labels(n)[0] AS label, count(*) AS nodes ORDER BY label'
  up
  q "UNWIND range(1, 5) AS i CREATE (:Story {uuid: 's'+i})<-[:PART_OF]-(:Article {uuid: 'a'+i})" >/dev/null
  say "Neo4j (drill instance): nodes before backup"
  q "$counts"
  say "Neo4j: neo4j-admin database dump (offline)"
  offline dump neo4j --to-path=/backups --overwrite-destination=true
  ls -lh "$OUT/neo4j.dump" | awk '{print "    size", $5}'
  say "Neo4j: delete every node"
  q 'MATCH (n) DETACH DELETE n' >/dev/null
  q 'MATCH (n) RETURN count(n) AS nodes'
  say "Neo4j: neo4j-admin database load (offline), count again"
  offline load neo4j --from-path=/backups --overwrite-destination=true
  q "$counts"
  say "Neo4j: LOAD CSV into throwaway label :ReportCsvDemo on drill instance, then delete"
  cat > "$OUT/neo4j-report-sources.csv" <<'CSV'
uuid,name,edition
csv-demo-1,VnExpress Demo,viet_nam
csv-demo-2,Tuoi Tre Demo,viet_nam
csv-demo-3,NHK World Demo,nhat_ban
CSV
  docker cp "$OUT/neo4j-report-sources.csv" "$name:/var/lib/neo4j/import/report-sources.csv"
  docker exec -u 0 "$name" chmod 644 /var/lib/neo4j/import/report-sources.csv
  q "LOAD CSV WITH HEADERS FROM 'file:///report-sources.csv' AS row CREATE (:ReportCsvDemo {uuid: row.uuid, name: row.name, edition: row.edition})" >/dev/null
  q "MATCH (n:ReportCsvDemo) RETURN count(n) AS imported_nodes"
  q "MATCH (n:ReportCsvDemo) DELETE n" >/dev/null
  q "MATCH (n:ReportCsvDemo) RETURN count(n) AS remaining_nodes"
  cleanup
}

rcli() { docker exec -i -e REDISCLI_AUTH vietfeed-redis redis-cli -n 2 "$@"; }

# Redis: BGSAVE writes the RDB snapshot, copied out as the backup. The drill deletes the
# report:* keys from the live server, then boots a throwaway Redis on the copied RDB file
# (restore) and counts them there, so the live dev Redis is never rolled back.
redis() {
  : "${REDISCLI_AUTH:?set REDISCLI_AUTH in your shell first (not printed)}"
  local before image
  image=$(docker inspect vietfeed-redis --format '{{.Config.Image}}')
  rcli DEL report:backup:zset >/dev/null
  rcli ZADD report:backup:zset 5 a 3 b 1 c >/dev/null
  say "Redis: keys in DB 2 before backup"
  rcli DBSIZE
  say "Redis: BGSAVE + copy dump.rdb"
  before=$(rcli LASTSAVE)
  echo "    LASTSAVE before: $before"
  rcli BGSAVE
  for _ in $(seq 1 30); do [ "$(rcli LASTSAVE)" != "$before" ] && break; sleep 1; done
  echo "    LASTSAVE after:  $(rcli LASTSAVE)"
  docker cp vietfeed-redis:/data/dump.rdb "$OUT/redis-dump.rdb"
  ls -lh "$OUT/redis-dump.rdb" | awk '{print "    size", $5}'
  say "Redis: DEL report:backup:zset on the live server"
  rcli DEL report:backup:zset
  rcli ZCARD report:backup:zset
  say "Redis: restore the RDB into a throwaway server, count again"
  docker rm -f vietfeed-redis-restore >/dev/null 2>&1 || true
  docker run -d --rm --name vietfeed-redis-restore -v "$OUT:/data" "$image" redis-server --dir /data --dbfilename redis-dump.rdb --save '' --appendonly no >/dev/null
  for _ in $(seq 1 20); do docker exec vietfeed-redis-restore redis-cli PING 2>/dev/null | grep -q PONG && break; sleep 1; done
  docker exec vietfeed-redis-restore redis-cli -n 2 DBSIZE
  docker exec vietfeed-redis-restore redis-cli -n 2 ZRANGE report:backup:zset 0 -1 WITHSCORES
  docker rm -f vietfeed-redis-restore >/dev/null

  say "Redis: AOF drill (CONFIG SET appendonly yes + BGREWRITEAOF, then restore original setting)"
  local orig_aof
  orig_aof=$(rcli --raw CONFIG GET appendonly | tail -n1 | tr -d '\r')
  restore_aof() { rcli CONFIG SET appendonly "$orig_aof" >/dev/null 2>&1 || true; }
  trap restore_aof EXIT
  echo "    original appendonly: $orig_aof"
  rcli CONFIG SET appendonly yes
  for _ in $(seq 1 20); do rcli INFO persistence | tr -d '\r' | grep -q "^aof_rewrite_in_progress:0$" && break; sleep 1; done
  rcli BGREWRITEAOF
  for _ in $(seq 1 20); do rcli INFO persistence | tr -d '\r' | grep -q "^aof_rewrite_in_progress:0$" && break; sleep 1; done
  docker exec vietfeed-redis ls -lh /data /data/appendonlydir 2>/dev/null || docker exec vietfeed-redis ls -lh /data
  rcli CONFIG SET appendonly "$orig_aof"
  echo "    restored appendonly: $(rcli --raw CONFIG GET appendonly | tail -n1 | tr -d '\r')"
  trap - EXIT
}

case "${1:-all}" in
  mongo) mongo ;;
  cassandra) cassandra ;;
  neo4j) neo4j ;;
  redis) redis ;;
  all) mongo; cassandra; neo4j; redis ;;
  *) echo "usage: $0 mongo|cassandra|neo4j|redis|all" >&2; exit 2 ;;
esac
say "Backups in $OUT"
