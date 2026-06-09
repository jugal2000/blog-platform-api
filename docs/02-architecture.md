# Architecture & System Design

## 1. Stack

| Layer | Choice | Rationale |
|-------|--------|-----------|
| Framework | Laravel 12 | Latest stable; first-class Sanctum, Scout, Notifications, queues, scheduler. |
| Language | PHP 8.2+ | Constructor property promotion, enums, readonly, typed everything. |
| Auth | Laravel Sanctum 4 | Stateless bearer tokens, per-token revocation. |
| Database | MySQL 8 (app) / SQLite in-memory (tests) | App per user choice; tests per brief. |
| Cache / Queue / Search | Database driver | Mandated by the brief; no external infra to stand up. |
| Images | Intervention Image 3 | Avatar thumbnailing (`cover()` crop). |
| Style / Tests | Laravel Pint, PHPUnit 11 | Required by E3. |

## 2. Request lifecycle

```
HTTP request
   │
   ▼
bootstrap/app.php  ── routing (api prefix), middleware aliases, JSON exception rendering
   │
   ▼
routes/api.php  ── throttle:api → auth:sanctum → role/verified.api → route
   │
   ▼
Form Request  ── authorize() + rules() + prepareForValidation() (sanitisation)
   │
   ▼
Controller (thin)  ── orchestrates: Policy check → Service(s) → Model(s)
   │
   ▼
Service layer  ── SlugGenerator · HtmlSanitizer · PostCacheService · DashboardStatsService · ImageService
   │
   ▼
Eloquent + MySQL    (queued Notifications dispatched to the jobs table)
   │
   ▼
API Resource  ── the ONLY thing serialised back to the client (never a raw model)
```

## 3. Layering and responsibilities

**Controllers are thin.** They never validate inline (Form Requests do that), never return
raw models (Resources do that), and never embed role logic (Policies/Gates do that). They
coordinate: authorize, call a service, return a resource.

**Form Requests** own validation *and* input shaping. Post/comment bodies are sanitised in
`prepareForValidation()` by delegating to `HtmlSanitizer`, so unsafe HTML never reaches the
database and sanitisation is not duplicated across controllers.

**Services** hold reusable, testable logic:

- `SlugGenerator` — collision-free slugs in a single query.
- `HtmlSanitizer` — `stripAll()` for comments, `allowBasic()` (whitelist) for post bodies.
- `PostCacheService` — the single home for all cache keys, TTLs, and invalidation.
- `DashboardStatsService` — one correlated-subquery round-trip for admin stats.
- `ImageService` — storage + thumbnailing + orphan cleanup.

**Policies + Gates** are the authorization boundary. Policies are explicitly registered in
`AppServiceProvider` (`Gate::policy()` in a loop — no auto-discovery). `Gate::before()` gives
admins a blanket pass. Two abilities (`access-admin-dashboard`, `manage-categories`) are
defined as Gates for actions not tied to a single model.

**Resources** are the serialization contract. `UserResource` exposes `email` only to self or
an admin; `PostResource` conditionally includes `highlighted_title` for search; counts come
from `whenCounted` so they only appear when eager-loaded.

## 4. Cross-cutting concerns

**Rate limiting** is configured as named limiters in `AppServiceProvider`
(`RateLimiter::for('api'|'login'|'likes')`) and attached in routes via
`throttle:api|login|likes`. The `api` limiter returns 60/min for guests and 300/min for
authenticated users from a single definition.

**Caching** uses versioned-namespace invalidation (see
[database design](03-database-design.md) and the README key table). All `Cache::` access is
funnelled through `PostCacheService`; controllers depend on the service, not the facade.

**Notifications** implement `ShouldQueue` and use the `database` channel (registration also
uses `mail`). They are dispatched from controllers/observers and processed by `queue:work`.

**Eager loading** is standardised: `PostController` defines `WITH` and `WITH_COUNT` constants
reused on every endpoint that returns posts, guaranteeing a flat query count (proven in
`PostIndexNPlusOneTest`).

**Scheduling** lives in `routes/console.php`: a daily draft-archival command (writes a log to
`storage/logs/archive_YYYY-MM-DD.log`) and an hourly top-posts recalculation into the
`top_posts` cache key.

## 5. Error handling

`bootstrap/app.php` forces JSON responses for `api/*` and maps exceptions to the correct
status codes: validation → 422 (with `errors`), authentication → 401, authorization → 403,
model-not-found / no-route → 404. Clients therefore always receive a predictable JSON shape.

## 6. Security posture

- Tokens are per-device and individually revocable; logout revokes only the current token.
- Login is blocked until email verification; verification links are signed and time-bound.
- All write validation flows through Form Requests; HTML is sanitised before persistence.
- Authorization is centralised in Policies/Gates and exercised by feature tests.
- Rate limits protect login (5/min/IP, 429 + Retry-After) and likes (10/min/user).
- No credentials are hard-coded; all secrets come from `.env`.
- Uploaded files are validated (type + 2 MB) and cleaned up on delete to avoid orphans.
