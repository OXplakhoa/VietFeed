# Gate Reports

Milestone verification and acceptance reports for the VietFeed NoSQL + StoryLens gates (gate scope: [`docs/planning/technical-gates.md`](../planning/technical-gates.md)).

| Gate | Report | Summary |
|---|---|---|
| Gate 5 (#15) | [15-redis-cutover.md](15-redis-cutover.md) | Redis NoSQL DB2 isolation, bounded Streams consumer/DLQ, rebuildable trending, and flush/rebuild proof |
| Gate 6 PR-A | [6A-storylens-tracer.md](6A-storylens-tracer.md) | Canonical RSS-to-Story ingest, shared bounded Redis Streams consumer, Cassandra timeline, Neo4j graph, and Mongo replay |
| Gate 6 PR-B | [6B-storylens-tracer.md](6B-storylens-tracer.md) | Progressive StoryLens HTTP/Blade rendering, section polling, and admin processing/DLQ retry UI |
| Gate 7 | [7-stripe-billing.md](7-stripe-billing.md) | Stripe-to-Mongo billing: direct Stripe SDK Checkout/Portal, signed idempotent webhooks, and MongoDB subscription projection |
| Gate 8 | [8-api-tokens.md](8-api-tokens.md) | Stateless `/api/v1` opaque access/refresh token families in Redis with Lua rotation, reuse detection, and epoch revocation |
| Gate 9a | [9a-report-repair.md](9a-report-repair.md) | Report repair and moderation acceptance: baseline defect fixes, comment snapshots, sanction enforcement, and appeal/revoke rules |
| Gate 9b | [9b-moderation-nosql.md](9b-moderation-nosql.md) | Moderation on MongoDB, Redis priority review queue, and Cassandra decision audit trail |
| Gate 9.5 slice 1 | [9.5-1-sql-cutover-config.md](9.5-1-sql-cutover-config.md) | Category and Source models, navigation cache, and admin CRUD migrated to MongoDB |
| Gate 9.5 slice 2 | [9.5-2-sql-cutover-comments.md](9.5-2-sql-cutover-comments.md) | Threaded comments, reply cascade, and moderation hide/unhide migrated to MongoDB with Cassandra `comment_ref` |
| Gate 9.5 slice 3a | [9.5-3a-sql-cutover-interactions.md](9.5-3a-sql-cutover-interactions.md) | Bookmark and Boost current state on MongoDB with Redis Streams trending and Cassandra user/article activity tables |
| Gate 9.5 slice 3b | [9.5-3b-sql-cutover-reading-pass.md](9.5-3b-sql-cutover-reading-pass.md) | Reading Pass quotas via Redis Lua atomic counters, MongoDB unlock ledger, and Cassandra unlock history |
| Gate 9.5 slice 4 | [9.5-4-sql-cutover-source-history.md](9.5-4-sql-cutover-source-history.md) | Source fetch history projected via Redis Streams to Cassandra per-source and global daily tables |
| Gate 9.5 slice 5 | [9.5-5-sql-cutover-removal.md](9.5-5-sql-cutover-removal.md) | Final SQL runtime and SQLite test removal: MongoDB-only DB connection, Redis reset tokens, and no-SQL test guard |
| Gate 9.6 | [9.6-storylens-ai-brief.md](9.6-storylens-ai-brief.md) | StoryLens AI brief generation with structured validation, extractive fallback, and editorial review |
| Gate 9.7a | [9.7a-rbac.md](9.7a-rbac.md) | Fixed-permission admin RBAC, concurrent Super Admin guard in MongoDB, and Cassandra authorization audit |
| Gate 9.7b | [9.7b-account-lifecycle.md](9.7b-account-lifecycle.md) | Account deletion lifecycle, 30-day recovery window, checkpointed multi-store purge, and email-change security hardening |
| Gate 10.1 | [10.1-demo-readiness.md](10.1-demo-readiness.md) | Demo readiness wiring: scheduled projection consumers with runtime budgets, fixture links, and deterministic synthetic workload |
