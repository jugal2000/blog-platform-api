# Requirements Analysis

This document restates the assessment requirements as an engineering specification, records
the decisions made where the brief left room for judgement, and notes the assumptions under
which the implementation was built. Section identifiers (A1–E3) map to the source brief and
are carried through to the [traceability matrix](04-traceability-matrix.md).

## 1. Scope

A JSON-only RESTful blog platform API. Core domains:

- **Identity & access** — registration, email verification, Sanctum token auth, three-role
  RBAC, following.
- **Content** — posts (draft/published/archived lifecycle, soft deletes, slugs, views,
  cover images), one level of threaded comments, admin-managed categories, on-the-fly tags.
- **Engagement** — likes, personalised feed, search, notifications.
- **Operations** — caching, rate limiting, scheduled maintenance, media handling.

Out of scope: any front-end, real-time/websocket delivery, payment, third-party RBAC or
permission packages (explicitly forbidden), and non-database queue/cache/search drivers.

## 2. Functional requirements (condensed)

| Group | Requirement | Source |
|-------|-------------|--------|
| Auth | Register (no token, send verification), login (token, block unverified), logout (current token only), me, update profile, change password (require current) | A2 |
| Posts | List published (paginate 10, filter by category/tag slug, sort latest/oldest/most-viewed/most-liked), create (verified-only, slug auto-gen with `-2/-3` collision handling), show (atomic view increment, eager-load), update (owner), soft delete (owner/admin), restore, status transition (owner; draft→published→archived), like toggle (idempotent) | A3 |
| Comments | One-level threading, top-level list with reply_count, add comment, reply (reject reply-to-reply), edit within 15 min (else 403), soft delete with cascade to replies | A4 |
| Taxonomy | Categories list (with post_count), create (admin), category posts; tags list (with post_count), tag posts; tags created on save | A5 |
| RBAC | admin/editor/reader via Policies + Gates (explicit registration, no hard-coding), reader on registration, `user:assign-role` idempotent command, admin dashboard (single round-trip), admin user soft delete | B1 |
| Social | Follow toggle (no self-follow, no duplicates), followers, following, feed (followed authors, latest first) | B2 |
| Search | Scout DB driver across title+body, relevance order, `highlighted_title` with `<mark>`, cache 5 min keyed on query, invalidate on post update | B3 |
| Notifications | Queued DB notifications: register (db+email), post published (followers), comment (owner, skip self), reply (parent owner), like milestone (10/50/100/500); list (unread first), mark one/all read | B4 |
| Media | Public-disk storage with full URL, max 2 MB jpeg/png, 300×300 avatar thumbnail (Intervention), orphan cleanup on (soft) delete via model events; cover upload/delete, avatar upload | B5 |
| Scheduling | Daily archive of >30-day drafts with log file; hourly top-10 recalculation into `top_posts` (TTL 1h); trending endpoint with DB fallback | B6 |

## 3. Non-functional requirements

| Concern | Requirement | Source |
|---------|-------------|--------|
| Rate limiting | 60/min unauth, 300/min auth, 5/min/IP login (429 + Retry-After), 10/min/user likes | C1 |
| Authorization | Explicit policy registration; A-can't-edit-B's-post; A-can't-delete-B's-comment unless admin; non-admins blocked from dashboard; covered by feature tests | C1 |
| Input sanitisation | Strip all HTML from comments; whitelist tags in post body; in a service/FormRequest, not inline | C1 |
| Performance | Eager loading on every collection; zero N+1 on post index with evidence; centralised cache with documented key convention and stated TTLs/invalidation; index-only migration with per-index rationale; single-round-trip dashboard | C2 |
| Testing | PHPUnit feature + unit tests against in-memory SQLite; factories for all entities; the ten named feature scenarios and three unit scenarios | D1, D2 |
| Dev standards | README as single source of truth; full `.env.example`; queue/scheduler ops; Makefile/npm `test:all`; Pint clean; `php -l` clean; clean migrate on fresh DB | E1–E3 |

## 4. Key decisions

**Database driver = MySQL** for the application (per the user's choice); the test suite uses
in-memory SQLite as mandated by the brief. The cache, queue, and search drivers are all the
**database** driver as the brief requires.

**Laravel 12 streamlined structure.** No `Http`/`Console` kernels; middleware, exception
rendering, and routing are wired in `bootstrap/app.php`; scheduling lives in
`routes/console.php`. This is the current framework convention and keeps the brief's "console
kernel" scheduling requirement satisfied through its modern equivalent.

**Editor vs. owner authorization.** B1 grants `editor` management of *any* post, while A3
restricts several actions to the *owner*. Resolved by scope: `update`/`delete`/`restore`
allow owner **or** editor; `status` transition and cover management remain **owner-only**
(matching the stricter A3 wording). Admins bypass everything via `Gate::before`.

**Login implies verified.** Because login is blocked until verification, every token holder
is already verified. The `verified.api` middleware on post creation is therefore
defence-in-depth rather than the primary gate.

**View counter vs. cache.** The single-post response is cached (60 min) but the view count is
incremented with an atomic `UPDATE` on every request, so the counter stays accurate even
while a cached body is served (the displayed number may briefly lag the true count — an
accepted, documented trade-off).

**Cache invalidation without tags.** The database cache store has no tag support, so
namespaces are invalidated by bumping an integer version counter embedded in the key; stale
keys become unreachable and expire naturally.

## 5. Assumptions

- A reviewer runs the project locally with MySQL available and follows the README verbatim.
- `MAIL_MAILER=log` is acceptable for review; the signed verification link is also delivered
  on the database notification channel, so no SMTP is needed to complete the flow.
- "Relevance" for the Scout database driver is the framework's built-in ranking; the
  `<mark>` highlight is applied to the matched query term in the title.
- Soft-deleted slugs remain reserved so a restored post never collides with a newer one.
