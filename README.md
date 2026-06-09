# Blog Platform API

A production-ready RESTful blog platform built with **Laravel 12** and **PHP 8.2+**. All
responses are JSON, served through API Resources, authenticated with Laravel Sanctum.
The codebase implements posts with threaded comments, likes, following/feeds, full-text
search (Scout database driver), role-based access control (Policies + Gates, no third-party
package), queued database notifications, media uploads with thumbnailing, centralised
caching, rate limiting, and scheduled maintenance jobs.

A reviewer should be able to clone the repo, follow this README top to bottom, and have the
API running and tested on a fresh machine with no guesswork.

---

## 1. Prerequisites

| Requirement | Version / Notes |
|-------------|-----------------|
| **PHP**     | **8.2 or higher** (8.3 recommended) |
| **Composer**| 2.x |
| **Database**| MySQL 8.0+ (or MariaDB 10.6+). SQLite is used automatically for the test suite. |
| **Node**    | Optional — only needed for the `npm run test:all` convenience script. |

### Required PHP extensions

These must be enabled (check with `php -m`):

```
bcmath   ctype   curl   dom   fileinfo   gd      json
mbstring openssl pcre   pdo   pdo_mysql  pdo_sqlite (for tests)
tokenizer xml    zip
```

`gd` is required by Intervention Image for avatar thumbnail generation. `pdo_sqlite` is
required to run the test suite (in-memory SQLite).

---

## 2. Environment

Copy the example environment file and generate an application key:

```bash
cp .env.example .env
php artisan key:generate
```

**Values you must change before the app will run** (everything else has a safe default):

| Key | What to set |
|-----|-------------|
| `DB_DATABASE` | Name of the MySQL database you create in step 3 (default `blog_platform`). |
| `DB_USERNAME` | Your MySQL user. |
| `DB_PASSWORD` | Your MySQL password. |
| `APP_URL` | The base URL the app is served from (used to build full media URLs and signed verification links). Default `http://localhost:8000`. |

`MAIL_MAILER` defaults to `log`, so verification emails are written to
`storage/logs/laravel.log` — no SMTP credentials required for local review. The signed
verification URL is also returned on the `database` notification channel.

No credentials are hard-coded anywhere in source; everything sensitive is read from `.env`.

---

## 3. Database

Create the database, run migrations, and seed demo data:

```bash
# Create the schema (any MySQL client works; example uses the CLI)
mysql -u root -p -e "CREATE DATABASE blog_platform CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# Run every migration on the fresh database, then seed roles + demo content
php artisan migrate --seed
```

`php artisan migrate` runs cleanly on a fresh database (a non-negotiable requirement). The
seeder (`DatabaseSeeder`) creates the three roles and three ready-to-use accounts plus demo
posts, categories, tags, and comments so the API is usable immediately:

| Account | Email | Password | Roles |
|---------|-------|----------|-------|
| Admin   | `admin@blog.test`  | `password` | admin, reader |
| Editor  | `editor@blog.test` | `password` | editor, reader |
| Reader  | `reader@blog.test` | `password` | reader |

To rebuild from scratch at any time:

```bash
php artisan migrate:refresh --seed
```

---

## 4. Queue worker

Notifications (registration email, post-published, comment, reply, like-milestone) are
**queued on the database driver**. Start a worker so they are processed:

```bash
php artisan queue:work --tries=3
```

Leave this running in a separate terminal during local development. Without a worker the
jobs sit in the `jobs` table and notifications will not be delivered.

---

## 5. Running tests

The full suite runs against an **in-memory SQLite** database (configured in `phpunit.xml`),
so it never touches your MySQL data:

```bash
php artisan test
```

---

## 6. Storage (public file access)

Uploaded avatars and post covers are stored on the `public` disk. Create the symlink so the
files are reachable over HTTP:

```bash
php artisan storage:link
```

---

## Quick start (copy-paste)

```bash
cp .env.example .env
composer install
php artisan key:generate
mysql -u root -p -e "CREATE DATABASE blog_platform CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan migrate --seed
php artisan storage:link
php artisan serve            # API now on http://localhost:8000
# in a second terminal:
php artisan queue:work --tries=3
```

---

## API overview

All routes are prefixed `/api/v1`. Full request/response detail lives in
[`docs/openapi.yaml`](docs/openapi.yaml) and the importable
[`docs/postman_collection.json`](docs/postman_collection.json).

| Area | Representative endpoints |
|------|--------------------------|
| Auth | `POST auth/register`, `POST auth/login`, `POST auth/logout`, `GET auth/me`, `PUT auth/profile`, `PUT auth/password`, `POST auth/avatar` |
| Posts | `GET posts`, `POST posts`, `GET posts/{slug}`, `PUT posts/{slug}`, `DELETE posts/{slug}`, `PATCH posts/{slug}/restore`, `PATCH posts/{slug}/status`, `POST posts/{slug}/like` |
| Comments | `GET posts/{slug}/comments`, `POST posts/{slug}/comments`, `POST posts/{slug}/comments/{id}/reply`, `PUT comments/{id}`, `DELETE comments/{id}` |
| Taxonomy | `GET categories`, `POST categories` (admin), `GET categories/{slug}`, `GET tags`, `GET tags/{slug}` |
| Social | `POST users/{id}/follow`, `GET users/{id}/followers`, `GET users/{id}/following`, `GET feed` |
| Search | `GET search?q=` |
| Notifications | `GET notifications`, `PATCH notifications/{id}/read`, `PATCH notifications/read-all` |
| Media | `POST posts/{slug}/cover`, `DELETE posts/{slug}/cover`, `POST auth/avatar` |
| Trending | `GET posts/trending` |
| Admin | `GET admin/dashboard`, `DELETE users/{id}` |

---

## Authentication flow

1. `POST auth/register` → creates the user (reader role), sends a verification notification
   (email + database with a signed link). **No token is returned yet.**
2. The user opens the signed link (`GET auth/verify-email/{id}/{hash}`) to verify.
3. `POST auth/login` → returns a Sanctum bearer token. **Login is blocked (403) until the
   email is verified.**
4. Send the token as `Authorization: Bearer {token}` on authenticated requests.
5. `POST auth/logout` revokes **only the current** token.

Creating posts additionally requires a verified email (`verified.api` middleware) as
defence-in-depth.

---

## Role-Based Access Control

Three roles — `admin`, `editor`, `reader`. A user may hold several; `reader` is granted on
registration. Authorization is enforced **entirely through Policies and Gates** — there are
no hard-coded role checks inside controllers.

- **Policies are explicitly registered** in `AppServiceProvider` (`Gate::policy(...)`), not
  auto-discovered.
- `Gate::before()` grants admins a global bypass (full access).
- `editor` can manage **any** post (create/edit/delete). `reader` can read, comment, like.
- Owner-only actions (status transition, cover management) are enforced in `PostPolicy`
  regardless of the editor bypass.

Assign roles from the CLI (idempotent — running twice is safe):

```bash
php artisan user:assign-role admin@blog.test admin
```

---

## Caching

All cache logic is centralised in `App\Services\PostCacheService` — there are **no scattered
`Cache::` calls in controllers**. The database cache driver has no tag support, so
namespaces are invalidated by **bumping an integer version counter**; stale keys simply
become unreachable and expire on their own.

### Key naming convention

| Key pattern | Contents | TTL | Invalidated on |
|-------------|----------|-----|----------------|
| `post:show:{slug}` | single post | 60 min | post update / delete |
| `posts:index:v{listVer}:{md5(filters)}` | listing for a page+filter combo | 10 min | any post change (version bump) |
| `categories:list:v{catVer}` | category list with counts | 60 min | category or post change |
| `search:v{searchVer}:{md5(q)}:p{page}` | search results | 5 min | any post update |
| `top_posts` | trending top-10 most-liked | 60 min | hourly recalculation job |

When a post is created, updated, or deleted, `PostCacheService::onPostChanged($slug)` forgets
the single-post key and bumps the listing, category, and search versions in one place.

---

## Performance — evidence of zero N+1 on the post index

The post listing eager-loads `author`, `categories`, `tags` and uses `withCount` for likes
and comments, so the query count is **flat regardless of how many posts exist**. This is
proven by an automated assertion in
[`tests/Feature/PostIndexNPlusOneTest.php`](tests/Feature/PostIndexNPlusOneTest.php):

```php
$this->seedPosts(3);
$few  = $this->countQueriesForIndex();   // query count with 3 posts
$this->seedPosts(15);                     // now 18 posts
$many = $this->countQueriesForIndex();   // query count with 18 posts
$this->assertSame($few, $many);           // identical => no N+1
```

Because the count does not grow with the row volume, the index is free of N+1 queries. The
same eager-load set (`PostController::WITH` / `WITH_COUNT`) is reused on every collection
endpoint. Laravel Debugbar is included as a dev dependency for manual inspection in the
browser.

### Query optimisation indexes

A dedicated, schema-free migration
(`database/migrations/2025_01_01_000099_add_performance_indexes.php`) adds, each with a
comment explaining why:

- Composite index on `posts(status, published_at)` — the listing filters by `status` and
  orders by `published_at`.
- Index on `comments(post_id, parent_id)` — top-level vs. reply lookups per post.
- Index on `post_likes(post_id)` — like counts and milestone checks per post.

The admin dashboard aggregates total users, posts, comments, and likes in a **single DB
round-trip** using correlated subqueries (`DashboardStatsService`).

---

## Background processes (Supervisor & scheduler)

### Supervisor — keep the queue worker alive

Create `/etc/supervisor/conf.d/blog-worker.conf`:

```ini
[program:blog-queue-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/blog-platform/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/blog-platform/storage/logs/worker.log
stopwaitsecs=3600
```

Then:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start blog-queue-worker:*
```

`autorestart=true` brings the worker back if it crashes. `stopwaitsecs=3600` gives an
in-flight job up to an hour to finish before Supervisor force-kills it.

### Cron — enable the Laravel scheduler

A single crontab entry runs the scheduler every minute; Laravel decides which tasks are due:

```cron
* * * * * cd /var/www/blog-platform && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled tasks (defined in `routes/console.php`):

- **Daily at 00:00** — archive posts in `draft` for over 30 days; a summary is written to
  `storage/logs/archive_YYYY-MM-DD.log`.
- **Hourly** — recalculate the top-10 most-liked published posts into the `top_posts` cache
  (TTL 1 hour).

### What happens to a job that is mid-execution when the process is killed?

If `queue:work` is killed (e.g. `SIGKILL`) while a job is running, that job is **not lost**:
because we use the database driver, the job row was *reserved* (its `reserved_at` timestamp
set) rather than deleted when picked up. Once `retry_after` (configured in `config/queue.php`,
default 90s) elapses without the job being completed, the job becomes visible again and a
worker re-runs it.

To prevent the job being **run twice** or lost:

- Set `retry_after` **higher than your longest job's runtime** so a still-running job is
  never released back to the queue prematurely.
- Use **graceful shutdown**: send `SIGTERM` (what `supervisorctl stop` does) instead of
  `SIGKILL`. The worker finishes the current job before exiting. `stopwaitsecs` in the
  Supervisor config preserves this grace period.
- Bound retries with `--tries=3`; exhausted jobs land in `failed_jobs` for inspection/replay
  via `php artisan queue:retry`.
- Make handlers **idempotent** (and/or use `ShouldBeUnique`) so that, in the worst case, a
  re-run produces no duplicate side effects.

---

## Code quality & verification (Section E3)

A `Makefile` and an npm script both run every check in sequence:

```bash
make test        # or: npm run test:all
```

This runs, in order:

1. `composer install` (ensures dependencies present)
2. `php -l` lint across `app/` and `routes/`
3. `php artisan pint --test` (code style check)
4. `php artisan migrate:fresh --seed --env=testing` (database integrity)
5. `php artisan test` (full PHPUnit suite — must be 0 failures)

Individual targets are also available: `make lint`, `make style`, `make migrate`, `make
phpunit`.

---

## Project structure (high level)

```
app/
  Console/Commands/        user:assign-role, posts:archive-stale-drafts, posts:recalculate-top
  Http/Controllers/Api/V1/ thin controllers, one per resource
  Http/Middleware/         EnsureUserHasRole, EnsureEmailIsVerifiedApi
  Http/Requests/           Form Requests — all validation lives here
  Http/Resources/          API Resources — the only thing returned to clients
  Models/                  Eloquent models (Post is Searchable + SoftDeletes)
  Notifications/           queued database notifications
  Policies/                explicitly registered authorization policies
  Providers/               AppServiceProvider — gates, policies, rate limiters
  Services/                SlugGenerator, HtmlSanitizer, PostCacheService,
                           DashboardStatsService, ImageService
database/migrations/       schema + a separate index-only migration
docs/                      OpenAPI spec, Postman collection, design docs
routes/                    api.php, console.php (scheduler)
tests/Feature, tests/Unit  PHPUnit suite
```

See [`docs/`](docs/) for the requirements analysis, architecture notes, database design, and
the requirement traceability matrix.
