#!/usr/bin/env bash
# Run the report queries against the LOCAL dev stack (docker-compose.yml containers).
#   scripts/nosql/run-queries.sh mongo|cassandra|neo4j|redis|all
# Credentials never appear on the command line or in output: Mongo and Neo4j read them
# from the container's own environment; Redis reads REDISCLI_AUTH from your shell.
set -euo pipefail
cd "$(dirname "$0")"

mongo() {
  docker exec -i vietfeed-mongo sh -c 'cat > /tmp/report-queries.js && mongosh --quiet -u "$MONGO_INITDB_ROOT_USERNAME" -p "$MONGO_INITDB_ROOT_PASSWORD" --authenticationDatabase admin /tmp/report-queries.js' < mongo-queries.js
}

cql() { docker exec -i vietfeed-cassandra cqlsh "$@"; }

# First value of one column from any row: real partition keys for the placeholders.
# A missing table or an empty one leaves the value empty: that query then just returns 0 rows.
first() { { cql -e "$1" 2>/dev/null || true; } | awk 'NR==4 && !/^\(/ {gsub(/^ +| +$/, ""); print; exit}'; }
pair() { { cql -e "$1" 2>/dev/null || true; } | awk -F'|' 'NR==4 && !/^\(/ {gsub(/ /, ""); print $1, $2; exit}'; }

cassandra() {
  local user month article day story source fday case
  read -r user month < <(pair "SELECT user_id, year_month FROM vietfeed.reads_by_user_month LIMIT 1") || true
  read -r article day < <(pair "SELECT article_id, activity_day FROM vietfeed.activity_by_article_day LIMIT 1") || true
  read -r source fday < <(pair "SELECT source_id, day FROM vietfeed.source_fetches_by_source_day LIMIT 1") || true
  story=$(first "SELECT story_id FROM vietfeed.story_events_by_story LIMIT 1")
  case=$(first "SELECT case_id FROM vietfeed.moderation_events_by_case LIMIT 1")
  sed -e "s/{{USER_ID}}/${user:-none}/g" -e "s/{{YEAR_MONTH}}/${month:-2026-12}/g" \
      -e "s/{{ARTICLE_ID}}/${article:-none}/g" -e "s/{{ACTIVITY_DAY}}/${day:-2026-12-11}/g" \
      -e "s/{{STORY_ID}}/${story:-00000000-0000-0000-0000-000000000000}/g" \
      -e "s/{{CASE_ID}}/${case:-00000000-0000-0000-0000-000000000000}/g" \
      -e "s/{{SOURCE_ID}}/${source:-none}/g" -e "s/{{DAY}}/${fday:-2026-12-11}/g" \
      cassandra-queries.cql | cql
}

neo4j() {
  docker exec -i vietfeed-neo4j sh -c 'cypher-shell -u "${NEO4J_AUTH%%/*}" -p "${NEO4J_AUTH#*/}" --format plain' < neo4j-queries.cypher
}

redis() {
  : "${REDISCLI_AUTH:?set REDISCLI_AUTH in your shell first (not printed)}"
  grep -v -E '^\s*(#|$)' redis-queries.redis | docker exec -i -e REDISCLI_AUTH vietfeed-redis redis-cli
}

case "${1:-all}" in
  mongo) mongo ;;
  cassandra) cassandra ;;
  neo4j) neo4j ;;
  redis) redis ;;
  all) mongo; cassandra; neo4j; redis ;;
  *) echo "usage: $0 mongo|cassandra|neo4j|redis|all" >&2; exit 2 ;;
esac
