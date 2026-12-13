-- VietFeed — Cassandra queries for the NoSQL report (docs/report/access-patterns.md).
-- LOCAL dev keyspace only. {{NAME}} placeholders are partition keys of real rows;
-- scripts/nosql/run-queries.sh cassandra fills them in. In cqlsh / DataStax Studio,
-- replace them by hand with values from the "SELECT ... LIMIT 1" lines in that script.
-- Every read below names the full partition key: no ALLOW FILTERING anywhere.

-- ---------- Basic ----------

-- Q-C01 (AP-14) 20 articles a user read this month, newest first
SELECT read_at, article_id FROM vietfeed.reads_by_user_month
WHERE user_id = '{{USER_ID}}' AND year_month = '{{YEAR_MONTH}}' LIMIT 20;

-- Q-C02 (AP-15) one article's bookmark/boost activity in one day
SELECT occurred_at, type, user_id FROM vietfeed.activity_by_article_day
WHERE article_id = '{{ARTICLE_ID}}' AND activity_day = '{{ACTIVITY_DAY}}' LIMIT 20;

-- Q-C03 (AP-16) how a story evolved, newest event first
SELECT occurred_at, aggregate_version, type, article_id FROM vietfeed.story_events_by_story
WHERE story_id = {{STORY_ID}};

-- Q-C06 (AP-18) the decision chain of one moderation case, oldest first
SELECT occurred_at, type, actor_id, case_version, note FROM vietfeed.moderation_events_by_case
WHERE case_id = {{CASE_ID}};

-- Q-C09 (AP-17) one RSS source's fetch attempts on one day
SELECT started_at, type, status, error_type FROM vietfeed.source_fetches_by_source_day
WHERE source_id = '{{SOURCE_ID}}' AND day = '{{DAY}}' LIMIT 20;

-- ---------- Advanced ----------

-- Q-C04 (AP-14) range on the clustering key: reads in the first half of the month
SELECT read_at, article_id FROM vietfeed.reads_by_user_month
WHERE user_id = '{{USER_ID}}' AND year_month = '{{YEAR_MONTH}}'
  AND read_at >= '{{YEAR_MONTH}}-01' AND read_at < '{{YEAR_MONTH}}-16';

-- Scratch table for the write demos, so application tables stay untouched.
CREATE TABLE IF NOT EXISTS vietfeed.report_demo_events (
  story_id uuid, occurred_at timestamp, event_id uuid, type text,
  PRIMARY KEY ((story_id), occurred_at, event_id)
) WITH CLUSTERING ORDER BY (occurred_at DESC, event_id ASC);
CREATE TABLE IF NOT EXISTS vietfeed.report_demo_events_by_type (
  type text, occurred_at timestamp, event_id uuid, story_id uuid,
  PRIMARY KEY ((type), occurred_at, event_id)
) WITH CLUSTERING ORDER BY (occurred_at DESC, event_id ASC);

-- Q-C05 (AP-14) write with a 90-day TTL, then read the remaining lifetime
INSERT INTO vietfeed.report_demo_events (story_id, occurred_at, event_id, type)
VALUES (11111111-1111-1111-1111-111111111111, '2026-12-11 08:00:00+0000', 22222222-2222-2222-2222-222222222222, 'ttl-demo')
USING TTL 7776000;
SELECT type, TTL(type) AS seconds_left FROM vietfeed.report_demo_events
WHERE story_id = 11111111-1111-1111-1111-111111111111;

-- Q-C07 (AP-16) lightweight transaction: the second identical insert is refused ([applied] = False)
INSERT INTO vietfeed.report_demo_events (story_id, occurred_at, event_id, type)
VALUES (11111111-1111-1111-1111-111111111111, '2026-12-11 09:00:00+0000', 33333333-3333-3333-3333-333333333333, 'lwt-demo')
IF NOT EXISTS;
INSERT INTO vietfeed.report_demo_events (story_id, occurred_at, event_id, type)
VALUES (11111111-1111-1111-1111-111111111111, '2026-12-11 09:00:00+0000', 33333333-3333-3333-3333-333333333333, 'lwt-demo')
IF NOT EXISTS;

-- Q-C08 (AP-15) one event written to two query tables atomically (logged batch)
BEGIN BATCH
  INSERT INTO vietfeed.report_demo_events (story_id, occurred_at, event_id, type)
  VALUES (11111111-1111-1111-1111-111111111111, '2026-12-11 10:00:00+0000', 44444444-4444-4444-4444-444444444444, 'batch-demo');
  INSERT INTO vietfeed.report_demo_events_by_type (type, occurred_at, event_id, story_id)
  VALUES ('batch-demo', '2026-12-11 10:00:00+0000', 44444444-4444-4444-4444-444444444444, 11111111-1111-1111-1111-111111111111);
APPLY BATCH;
SELECT occurred_at, type FROM vietfeed.report_demo_events WHERE story_id = 11111111-1111-1111-1111-111111111111;
SELECT occurred_at, story_id FROM vietfeed.report_demo_events_by_type WHERE type = 'batch-demo';

-- Q-C10 (báo cáo) Tạo secondary index trên cột type của bảng nháp report_demo_events và truy vấn lọc theo type (không dùng ALLOW FILTERING)
CREATE INDEX IF NOT EXISTS report_demo_events_type_idx ON vietfeed.report_demo_events (type);
SELECT story_id, occurred_at, event_id, type FROM vietfeed.report_demo_events
WHERE type = 'batch-demo';
