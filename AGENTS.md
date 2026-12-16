# AGENTS.md

Shared guidance for AI agents working in this repository.

## Commands

```bash
# Local NoSQL stores (Docker Compose: MongoDB, Cassandra, Neo4j, Redis)
docker compose up -d && ./scripts/nosql/health.sh --wait 120

# First-time setup
composer run setup          # install deps, copy .env, key:generate, migrate --force, build assets

# Development (runs 5 concurrent processes)
composer run dev            # artisan serve + queue:listen + pail + schedule:work + vite dev

# Individual processes
php artisan serve
npm run dev                 # Vite with HMR
php artisan queue:listen --queue=default,search,images --tries=1 --timeout=0
php artisan schedule:work   # drives projection consumers and RSS fetch schedule
php artisan pail            # live log viewer

# Assets
npm run build               # production Vite build -> public/build/

# Database (MongoDB index migrations; never run migrate:fresh or db:wipe on dev)
php artisan migrate
php artisan db:seed                              # all seeders
php artisan db:seed --class=CategorySeeder       # one seeder

# RSS feeds (also runs on scheduler every 30 min)
php artisan feeds:fetch

# Search index (Redis 8.4 Query Engine on DB 0; requires SEARCH_DRIVER=redis)
php artisan search:rebuild --days=30                   # zero-downtime alias swap (add --with-embeddings for Gemini)

# Tests (isolated NoSQL stores via phpunit.xml; fails if any SQL connection is touched)
composer run test                  # clears config cache, then runs Unit + Feature
php artisan test tests/Integration # opt-in driver & projection integration suite

# Code style
vendor/bin/pint             # Laravel Pint formatter
```

## Architecture

**Stack**: Laravel 13, PHP 8.3+ (`ext-mongodb`, `ext-redis`), MongoDB (`mongodb/laravel-mongodb`), Redis, Cassandra (`mroosz/php-cassandra`), Neo4j (`laudis/neo4j-php-client`), Blade + Bootstrap 5 + Alpine.js, Vite + Tailwind CSS. No SQL database is used at runtime.

- **MongoDB** (`config/database.php`, sole Laravel connection): canonical current state (users, roles/permissions, categories, sources, articles, `article_embeddings` vector cache, stories, comments, reports, sanctions, bookmarks, boosts, subscriptions, unlocks, failed jobs).
- **Redis**: sessions, cache, queues (`default`/`cache`), plus Streams, locks, trending, Reading Pass counters, API token state (`nosql`), and Redis 8.4 Query Engine search/vector index on DB 0 via the prefix-free `search` connection (`SEARCH_DRIVER=like|redis|legacy`).
- **Cassandra**: append-only history & audit (Story timeline, interactions, Reading Pass unlocks, source fetches, moderation and RBAC audit).
- **Neo4j**: rebuildable Story–Article–Source–Category graph projection.

### Request lifecycle

Public traffic hits controllers in `app/Http/Controllers/`. Authenticated web routes use Laravel Breeze middleware groups. Admin routes pass through `app/Http/Middleware/AdminMiddleware.php` plus fixed-permission RBAC Gates.

Route groups in `routes/web.php` (and `routes/api.php` for token-authenticated `/api/v1/*`):
- **Guest** — home, articles, categories, stories, search, auth pages
- **`auth`** — bookmark/boost toggle (soft-gated: returns JSON if unverified), reports
- **`auth` + `verified`** — bookmarks index, comments, profile, onboarding, billing
- **`auth` + `admin`** — `/admin/dashboard` and permission-gated admin areas
- **Web JSON API** — `/api/live-search`, `/api/articles`, `/api/ticker`, `/stories/{story}/sections`

### Models & relationships

- `User` — `role` (`'user'|'admin'|'super_admin'`), `permissions`, `favorite_category_ids`, `isAdmin()` / `isSuperAdmin()`, implements `MustVerifyEmail`
- `Article` — UUIDv7 `_id`, `original_url` dedup key, `readingTime` computed attribute
- `Comment` — threaded via `parent_id`
- `Source` — RSS feed config; tracks `last_fetched_at` and health metrics

### RSS aggregation

`app/Console/Commands/FetchFeeds.php` — scheduled every 30 min (`routes/console.php`). Uses `SimpleXML` with entity decoding for Vietnamese text. Calls `updateOrCreate` on `original_url` to avoid duplicates. Extracts images from enclosure, `media:content`, or inline `<img>` tags.

### Frontend interactivity (`resources/js/app.js`)

Client-side logic lives in `resources/js/app.js`: dark mode (`localStorage`), auto-hide navbar on scroll, sticky category tabs, bookmark/boost toggle AJAX, live search dropdown (min 2 chars), infinite scroll, comment reply toggle, email verification modal, StoryLens section polling.

### Views

Blade templates in `resources/views/` grouped by feature: `home/`, `articles/`, `stories/`, `auth/`, `admin/`, `bookmarks/`, `search/`, `profile/`, `onboarding/`, `categories/`, `account/`. Shared components in `components/`. Two layouts: `AppLayout` (navbar + sidebar) and `GuestLayout` (auth pages). Bootstrap 5 pagination is configured in `AppServiceProvider`.

## Key config

- `APP_URL=http://vietfeed.test` locally; `APP_LOCALE=vi`; timezone UTC
- `database.default` is `mongodb` (sole connection in `config/database.php`; no SQL driver configured)
- Session (`config/session.php`), cache (`config/cache.php`), and queue (`config/queue.php`) default to the **redis** driver (failed jobs and batches use MongoDB)
- Local Docker stack (`docker-compose.yml`, loopback `127.0.0.1` only): MongoDB `:27017`, Cassandra `:9042`, Neo4j `:7687`/`:7474`, Redis 8.4 `:6379` (DB 0 default + Query Engine `search`, DB 1 cache, DB 2 nosql)
- Tests (`phpunit.xml` + `Tests\TestCase`) run against isolated stores (`MONGO_DB=vietfeed_test`, `CASSANDRA_KEYSPACE=vietfeed_test`, Redis DB 15, array cache/session, sync queue, `AI_PROVIDER=none`) and fail if any SQL connection is used

## Docs map

- `README.md` — project overview, local setup, features, and status
- `CONTEXT.md` — product domain vocabulary and terms to avoid
- `docs/API.md` — web JSON, `/api/v1` token API, and internal search endpoints
- `docs/architecture/` — database feature map and system flow (`project-flow.md`)
- `docs/database/nosql-local.md` — local NoSQL stack, schemas, and per-gate operating notes
- `docs/gates/` — milestone gate reports and verification records
- `deploy/README.md` — self-hosted demo deployment runbook
- `docs/agents/` — issue-tracker and domain-doc conventions for agent skills

## Agent skills

### Issue tracker

Issues live as GitHub issues (gh CLI). See `docs/agents/issue-tracker.md`.

### Domain docs

Single-context: root CONTEXT.md + docs/adr/. See `docs/agents/domain.md`.
