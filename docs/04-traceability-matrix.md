# Requirement Traceability Matrix

Every requirement in the assessment brief mapped to the artifact(s) that satisfy it. Section
IDs match the brief. Status is **Done** for all rows; the right-most column lists the
implementing file(s) and, where relevant, the proving test.

## Instructions / Non-negotiable rules

| # | Requirement | Implementation | Test / Evidence |
|---|-------------|----------------|-----------------|
| I1 | Laravel latest stable, PHP 8.2+ | `composer.json` (`php ^8.2`, `laravel/framework ^12`) | — |
| I2 | All responses JSON via API Resources, never raw models | `app/Http/Resources/*`; controllers return Resources only | All feature tests assert JSON structure |
| I3 | Sanctum auth | `AuthController`, `config/sanctum.php`, `bootstrap/app.php` statefulApi | `AdminAccessTest`, `PostManagementTest` |
| I4 | `migrate` clean on fresh DB | `database/migrations/*` (ordered, FK-safe) | `make migrate` |
| I5 | Form Requests for all validation, no inline `validate()` | `app/Http/Requests/**` | `PostManagementTest` (422 path) |
| I6 | Soft deletes + restore endpoint | `User`/`Post`/`Comment` use `SoftDeletes`; `PostController@restore` | `PostManagementTest` restore |
| I7 | README with setup, `.env.example`, test command | `README.md`, `.env.example` | — |
| N1 | `migrate` clean (auto-fail if broken) | migrations ordered; index migration last | `make migrate` |
| N2 | No hard-coded credentials | all secrets from `.env`; `.env.example` keys only | — |
| N3 | API Resources not raw models | `app/Http/Resources/**` | feature tests |
| N4 | No inline `validate()` | Form Requests only | grep: no `->validate(` in controllers |

## Section A — Application Development

### A1 Data Model

| # | Requirement | Implementation |
|---|-------------|----------------|
| A1.1 | users (+bio, avatar_url, email_verified_at, softDeletes) | `..._create_users_table.php`, `Models/User.php` |
| A1.2 | posts (status enum, published_at, views, softDeletes) | `..._create_posts_table.php`, `Models/Post.php` |
| A1.3 | categories + post_category pivot | `..._create_categories_table.php`, `..._create_post_category_table.php` |
| A1.4 | tags + post_tag pivot | `..._create_tags_table.php`, `..._create_post_tag_table.php` |
| A1.5 | comments (parent_id self-FK, softDeletes) | `..._create_comments_table.php`, `Models/Comment.php` |
| A1.6 | post_likes unique(post_id,user_id) | `..._create_post_likes_table.php` |
| A1.7 | followers unique(follower_id,following_id) | `..._create_followers_table.php` |
| A1.8 | Thoughtful indexing | `2025_01_01_000099_add_performance_indexes.php` |

### A2 Authentication

| # | Requirement | Implementation | Test |
|---|-------------|----------------|------|
| A2.1 | Register, send verification, return user not token | `AuthController@register`, `VerifyEmailNotification` | — |
| A2.2 | Login returns token; block unverified | `AuthController@login`, `LoginRequest` | `AdminAccessTest` (verified login) |
| A2.3 | Logout revokes current token only | `AuthController@logout` (`currentAccessToken()->delete()`) | — |
| A2.4 | Me | `AuthController@me` | — |
| A2.5 | Update profile (name, bio, avatar_url) | `AuthController@updateProfile`, `UpdateProfileRequest` | — |
| A2.6 | Change password (require current) | `AuthController@updatePassword`, `ChangePasswordRequest` | — |

### A3 Posts

| # | Requirement | Implementation | Test |
|---|-------------|----------------|------|
| A3.1 | List published, paginate 10, filter category/tag, sort latest/oldest/most-viewed/most-liked | `PostController@index`, `applySort` | `PostIndexNPlusOneTest` |
| A3.2 | Create, slug auto-gen + `-2/-3` collisions, verified-only | `PostController@store`, `SlugGenerator`, `verified.api` | `PostManagementTest`, `SlugGeneratorTest` |
| A3.3 | Show, atomic view increment, eager-load author/categories/tags/like count | `PostController@show` | `PostIndexNPlusOneTest` (eager set) |
| A3.4 | Update, owner only | `PostController@update`, `PostPolicy@update` | `PostManagementTest` (403) |
| A3.5 | Soft delete, owner or admin | `PostController@destroy`, `PostPolicy@delete` | `PostManagementTest` |
| A3.6 | Restore, owner or admin | `PostController@restore`, `PostPolicy@restore` | `PostManagementTest` |
| A3.7 | Status transition owner-only; draft→published→archived; set published_at | `PostController@updateStatus`, `UpdatePostStatusRequest`, `PostPolicy@manageStatus` | — |
| A3.8 | Like toggle idempotent; unlike-never-liked no-op | `PostController@toggleLike` (`firstOrCreate`) | `LikeTest` |

### A4 Comments

| # | Requirement | Implementation | Test |
|---|-------------|----------------|------|
| A4.1 | Top-level list with reply_count, paginated | `CommentController@index`, `CommentResource` | — |
| A4.2 | Add top-level comment, auth only | `CommentController@store`, `StoreCommentRequest` | — |
| A4.3 | Reply; reject if target is a reply | `CommentController@reply`, `ReplyCommentRequest` | `CommentTest` (422) |
| A4.4 | Edit own within 15 min, else 403 | `CommentController@update`, `Comment::isWithinEditWindow` | `CommentTest` |
| A4.5 | Soft delete owner/admin; cascade to replies | `CommentController@destroy`, `CommentPolicy` | `CommentTest` (cascade) |

### A5 Categories & Tags

| # | Requirement | Implementation |
|---|-------------|----------------|
| A5.1 | Categories list with post_count | `CategoryController@index`, `CategoryResource` |
| A5.2 | Create category, admin only | `CategoryController@store`, `StoreCategoryRequest`, route `role:admin` |
| A5.3 | Category posts, paginated | `CategoryController@show` |
| A5.4 | Tags list with post_count | `TagController@index`, `TagResource` |
| A5.5 | Tag posts, paginated | `TagController@show` |
| A5.6 | Tags created on-the-fly on save | `PostController::syncRelations` (`firstOrCreate`) |

## Section B — Advanced Features

### B1 RBAC

| # | Requirement | Implementation | Test |
|---|-------------|----------------|------|
| B1.1 | 3 roles; multiple per user; reader on register | `Models/Role.php`, `role_user`, `AuthController@register` | — |
| B1.2 | admin full access | `AppServiceProvider` `Gate::before` | `AdminAccessTest` |
| B1.3 | editor manages any post | `PostPolicy` (owner‖editor) | — |
| B1.4 | reader read/comment/like only | policies deny others | `AdminAccessTest` (403) |
| B1.5 | Policies + Gates, explicit registration, no hard-coded checks | `AppServiceProvider` (`Gate::policy` loop) | — |
| B1.6 | `user:assign-role` idempotent | `AssignRoleCommand` (`syncWithoutDetaching`) | — |
| B1.7 | Admin dashboard, single round-trip | `DashboardController`, `DashboardStatsService` | `AdminAccessTest` |
| B1.8 | Admin soft delete user | `UserController@destroy`, `UserPolicy` | — |

### B2 Following & Feed

| # | Requirement | Implementation | Test |
|---|-------------|----------------|------|
| B2.1 | Follow toggle | `UserController@follow` | `FollowTest` |
| B2.2 | No self-follow (clear error) | `UserController@follow` (422 ValidationException) | `FollowTest` |
| B2.3 | No duplicate follow | `syncWithoutDetaching` + unique constraint | `FollowTest` |
| B2.4 | Followers / following lists | `UserController@followers/following` | — |
| B2.5 | Feed: followed authors, latest first, paginated | `FeedController@index` | — |

### B3 Search

| # | Requirement | Implementation |
|---|-------------|----------------|
| B3.1 | Scout DB driver, title+body | `Post` `Searchable`/`toSearchableArray`, `config/scout.php` |
| B3.2 | Relevance order, published only | `SearchController@index` |
| B3.3 | `highlighted_title` with `<mark>` | `SearchController` + `PostResource` |
| B3.4 | Cache 5 min keyed on query; invalidate on post update | `PostCacheService::rememberSearch` / `invalidateSearch` |

### B4 Notifications

| # | Requirement | Implementation |
|---|-------------|----------------|
| B4.1 | Queued DB notifications | all `Notifications/*` implement `ShouldQueue`, `database` channel |
| B4.2 | Register: db + email + verification link | `VerifyEmailNotification` |
| B4.3 | Post published → followers | `PostPublishedNotification`, `PostController::notifyFollowersOfPublish` |
| B4.4 | Comment → owner, skip self | `CommentAddedNotification`, `CommentController@store` |
| B4.5 | Reply → parent owner | `CommentReplyNotification`, `CommentController@reply` |
| B4.6 | Like milestone 10/50/100/500 | `LikeMilestoneNotification`, `PostController` MILESTONES |
| B4.7 | List unread-first; mark one/all read | `NotificationController` |

### B5 Media

| # | Requirement | Implementation |
|---|-------------|----------------|
| B5.1 | Public disk, full URL in resource | `ImageService`, `PostResource`/`UserResource` |
| B5.2 | Max 2 MB, jpeg/png | `AvatarUploadRequest`, `CoverUploadRequest` |
| B5.3 | 300×300 avatar thumbnail (Intervention) | `ImageService::storeAvatar` (`cover(300,300)`) |
| B5.4 | No orphan files on (soft) delete via model events | `Post::booted()` deleting event → `ImageService::deleteByUrl` |
| B5.5 | Cover upload/delete owner-only; avatar upload | `PostCoverController`, `AuthController@uploadAvatar` |

### B6 Scheduled Tasks

| # | Requirement | Implementation |
|---|-------------|----------------|
| B6.1 | Daily: archive >30-day drafts + log file | `ArchiveStaleDraftsCommand`, `routes/console.php` dailyAt 00:00 |
| B6.2 | Hourly: top-10 most-liked into `top_posts` TTL 1h | `RecalculateTopPostsCommand`, `routes/console.php` hourly |
| B6.3 | Trending endpoint, cache with DB fallback | `PostController@trending`, `PostCacheService::getTopPosts` |

## Section C — Security & Performance

### C1 Security

| # | Requirement | Implementation | Test |
|---|-------------|----------------|------|
| C1.1 | 60/min unauth, 300/min auth | `AppServiceProvider` `RateLimiter::for('api')` | — |
| C1.2 | Login 5/min/IP, 429 + Retry-After | `RateLimiter::for('login')`, `throttle:login` | — |
| C1.3 | Likes 10/min/user | `RateLimiter::for('likes')`, `throttle:likes` | — |
| C1.4 | Explicit policy registration | `AppServiceProvider` | — |
| C1.5 | A can't edit/delete B's post | `PostPolicy` | `PostManagementTest` (403) |
| C1.6 | A can't delete B's comment unless admin | `CommentPolicy` | `CommentTest` |
| C1.7 | Non-admins blocked from dashboard | `EnsureUserHasRole`, `DashboardController` gate | `AdminAccessTest` |
| C1.8 | Strip all HTML from comments | `HtmlSanitizer::stripAll`, `StoreCommentRequest` | `HtmlSanitizerTest` |
| C1.9 | Post body HTML whitelist | `HtmlSanitizer::allowBasic`, `StorePostRequest` | `HtmlSanitizerTest` |

### C2 Performance

| # | Requirement | Implementation | Test |
|---|-------------|----------------|------|
| C2.1 | Eager loading every collection; zero N+1 on index | `PostController` `WITH`/`WITH_COUNT` | `PostIndexNPlusOneTest` |
| C2.2 | README evidence of zero N+1 | `README.md` Performance section | `PostIndexNPlusOneTest` |
| C2.3 | Single post cache 60m, invalidate on update/delete | `PostCacheService::rememberPost`/`forgetPost` | `CacheInvalidationTest` |
| C2.4 | Listing cache 10m, invalidate on any post change | `PostCacheService::rememberListing`/`invalidatePostListings` | `CacheInvalidationTest` |
| C2.5 | Category cache 1h, invalidate on category/post change | `PostCacheService::rememberCategories`/`invalidateCategories` | `CacheInvalidationTest` |
| C2.6 | No scattered Cache:: calls; centralised | `PostCacheService` (only cache consumer) | — |
| C2.7 | Index-only migration with per-index comments | `2025_01_01_000099_add_performance_indexes.php` | — |
| C2.8 | Dashboard single round-trip | `DashboardStatsService` (one `selectOne`) | — |

## Section D — Testing

| # | Scenario | Test |
|---|----------|------|
| D1.1 | Unauthenticated create → 401, no record | `PostManagementTest` |
| D1.2 | Valid create → 201, record, resource shape | `PostManagementTest` |
| D1.3 | Missing fields → 422, errors array | `PostManagementTest` |
| D1.4 | A updates B's post → 403, unchanged | `PostManagementTest` |
| D1.5 | Soft delete then restore | `PostManagementTest` |
| D1.6 | Comment edit within/after 15 min | `CommentTest` |
| D1.7 | Like toggle idempotent | `LikeTest` |
| D1.8 | Non-admin (unauth + reader) dashboard → 403/401 | `AdminAccessTest` |
| D1.9 | Parent comment delete cascades to replies | `CommentTest` |
| D1.10 | Cannot follow self → 422, no record | `FollowTest` |
| D2.1 | Slug generation hello → hello-2 → hello-3 | `SlugGeneratorTest` |
| D2.2 | HTML sanitisation (comments stripped, post whitelist survives) | `HtmlSanitizerTest` |
| D2.3 | Cache invalidation — correct key flushed on post update | `CacheInvalidationTest` |

## Section E — Local Development Standards

| # | Requirement | Implementation |
|---|-------------|----------------|
| E1.1 | Prerequisites (PHP, extensions, Composer) | `README.md` §1 |
| E1.2 | Environment (`.env` copy, values to change) | `README.md` §2, `.env.example` |
| E1.3 | Database (create, migrate, seed) | `README.md` §3 |
| E1.4 | Queue worker command | `README.md` §4 |
| E1.5 | Running tests (single command) | `README.md` §5 |
| E1.6 | Storage symlink | `README.md` §6 |
| E1.7 | `.env.example` with every key | `.env.example` |
| E2.1 | Supervisor `.conf` block | `README.md` Background processes |
| E2.2 | Crontab entry for scheduler | `README.md` Background processes |
| E2.3 | Mid-execution job kill explanation | `README.md` Background processes |
| E3.1 | All tests pass | `make phpunit` / `php artisan test` |
| E3.2 | Pint clean | `make style` |
| E3.3 | `migrate:refresh --seed` clean + demo seeder | `DatabaseSeeder`, `make migrate` |
| E3.4 | `php -l` clean across app/ and routes/ | `make lint` |
| E3.5 | Makefile / npm `test:all` | `Makefile`, `package.json` |

## Submission checklist

| Item | Location |
|------|----------|
| README satisfying E1 | `README.md` |
| `.env.example` with every key | `.env.example` |
| Postman collection / OpenAPI in `docs/` | `docs/postman_collection.json`, `docs/openapi.yaml` |
| Zero-N+1 evidence referenced from README | `README.md` → `tests/Feature/PostIndexNPlusOneTest.php` |
| Makefile / npm script for all checks | `Makefile`, `package.json` |
