// VietFeed — Neo4j queries for the NoSQL report (docs/report/access-patterns.md).
// LOCAL dev database only. Paste into Neo4j Browser one statement at a time, or run
//   scripts/nosql/run-queries.sh neo4j
// The graph is the StoryLens projection: (:Article)-[:PART_OF]->(:Story),
// (:Article)-[:FROM]->(:Source), (:Article)-[:IN]->(:Category).

// ---------- Basic ----------

// Q-N01 nodes per label
MATCH (n) RETURN labels(n)[0] AS label, count(*) AS nodes ORDER BY nodes DESC;

// Q-N03 uniqueness constraints on the canonical UUID (idempotent; also creates the backing index)
CREATE CONSTRAINT story_uuid IF NOT EXISTS FOR (s:Story) REQUIRE s.uuid IS UNIQUE;
CREATE CONSTRAINT article_uuid IF NOT EXISTS FOR (a:Article) REQUIRE a.uuid IS UNIQUE;
CREATE CONSTRAINT source_uuid IF NOT EXISTS FOR (s:Source) REQUIRE s.uuid IS UNIQUE;
CREATE CONSTRAINT category_uuid IF NOT EXISTS FOR (c:Category) REQUIRE c.uuid IS UNIQUE;
SHOW CONSTRAINTS YIELD name, labelsOrTypes, properties RETURN name, labelsOrTypes, properties;

// Q-N02 (AP-19) sources covering the story with the most articles
MATCH (s:Story)<-[:PART_OF]-(a:Article)
WITH s, count(a) AS size ORDER BY size DESC LIMIT 1
MATCH (s)<-[:PART_OF]-(a:Article)-[:FROM]->(src:Source)
RETURN s.title AS story, src.name AS source, count(DISTINCT a) AS articles
ORDER BY articles DESC;

// ---------- Advanced ----------

// Q-N04 (AP-20) related stories: other stories sharing sources with this one (2 hops)
MATCH (s:Story)<-[:PART_OF]-(a:Article)
WITH s, count(a) AS size ORDER BY size DESC LIMIT 1
MATCH (s)<-[:PART_OF]-(:Article)-[:FROM]->(src:Source)<-[:FROM]-(:Article)-[:PART_OF]->(other:Story)
WHERE other <> s
RETURN other.title AS related_story, count(DISTINCT src) AS shared_sources, collect(DISTINCT src.name)[0..3] AS via
ORDER BY shared_sources DESC LIMIT 5;

// Q-N05 (AP-20) shortest path between two sources through shared stories
MATCH (a:Source), (b:Source) WHERE a.uuid < b.uuid
WITH a, b LIMIT 1
MATCH p = shortestPath((a)-[:FROM|PART_OF*..6]-(b))
RETURN a.name AS from_source, b.name AS to_source, length(p) AS hops,
       [n IN nodes(p) | coalesce(n.name, n.title)] AS path;

// Q-N06 (AP-19) PROFILE: the lookup should start with a NodeUniqueIndexSeek on Story.uuid
MATCH (s:Story) WITH s.uuid AS id LIMIT 1
CALL {
  WITH id
  MATCH (:Story {uuid: id})<-[:PART_OF]-(a:Article)-[:FROM]->(src:Source)
  RETURN src.name AS source, count(DISTINCT a) AS articles
}
RETURN source, articles;
// In Neo4j Browser run the same lookup with a literal id and the PROFILE prefix:
// PROFILE MATCH (:Story {uuid: '<story-uuid>'})<-[:PART_OF]-(a:Article)-[:FROM]->(src:Source)
//         RETURN src.name, count(DISTINCT a);

// Q-N07 (báo cáo) Tính độ trung tâm bậc (degree centrality) của các node Source theo số bài viết và số Story phủ sóng
MATCH (src:Source)<-[:FROM]-(a:Article)
OPTIONAL MATCH (a)-[:PART_OF]->(s:Story)
RETURN src.name AS source, count(DISTINCT a) AS degree_articles, count(DISTINCT s) AS stories_covered
ORDER BY degree_articles DESC, stories_covered DESC;

// Q-N08 (báo cáo) Phân cụm Story theo nguồn tin chung (góc nhìn cộng đồng đồ thị chỉ đọc bằng Cypher thuần)
MATCH (s1:Story)<-[:PART_OF]-(:Article)-[:FROM]->(src:Source)<-[:FROM]-(:Article)-[:PART_OF]->(s2:Story)
WHERE s1.uuid < s2.uuid
WITH s1, s2, collect(DISTINCT src.name) AS shared_sources
RETURN s1.title AS story_a, s2.title AS story_b, size(shared_sources) AS shared_source_count, shared_sources
ORDER BY shared_source_count DESC;
