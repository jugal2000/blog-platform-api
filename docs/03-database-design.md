# Database Design

## 1. Entity-relationship overview

```
users ──< posts ──< comments ──< comments (self, parent_id, one level)
  │         │  └─< post_likes >── users
  │         ├─< post_category >── categories
  │         └─< post_tag >── tags
  │
  ├──< followers (follower_id → users, following_id → users)
  └──< notifications

roles >── role_user ──< users   (many-to-many)
```

- `users 1—N posts` (`posts.user_id`).
- `posts N—M categories` via `post_category`; `posts N—M tags` via `post_tag`.
- `posts 1—N comments`; `comments` self-references `parent_id` (one level of threading).
- `post_likes` is a join of `posts`/`users` with `unique(post_id, user_id)`.
- `followers` is a self-referential M—N on `users` with `unique(follower_id, following_id)`.
- `roles N—M users` via `role_user` (composite PK).

## 2. Tables and key columns

| Table | Notable columns | Constraints |
|-------|-----------------|-------------|
| `users` | name, email, password, bio (nullable), avatar_url (nullable), email_verified_at, softDeletes | `email` unique |
| `posts` | user_id (FK), title, slug, body, status enum(draft/published/archived), published_at (nullable), views default 0, cover_image_url (nullable), softDeletes | `slug` unique; FK→users |
| `categories` | name, slug | `slug` unique |
| `post_category` | post_id, category_id | composite, FKs cascade |
| `tags` | name, slug | `slug` unique |
| `post_tag` | post_id, tag_id | composite, FKs cascade |
| `comments` | post_id (FK), user_id (FK), parent_id (nullable self-FK, cascade), body, softDeletes | FK→posts, FK→users, FK→comments |
| `post_likes` | post_id (FK), user_id (FK) | `unique(post_id, user_id)` |
| `followers` | follower_id (FK), following_id (FK) | `unique(follower_id, following_id)` |
| `roles` / `role_user` | name; (role_id, user_id) | role_user composite PK |
| `notifications` | Laravel's UUID notifications table | indexed (notifiable, read_at) |

Relationships are enforced at the database level with foreign keys (a brief requirement),
not just in Eloquent.

## 3. Indexing strategy

Indexes are added **only where queries need them**, not blindly. Beyond the implicit indexes
(primary keys, uniques, and FK columns), a dedicated **index-only migration**
(`2025_01_01_000099_add_performance_indexes.php`) adds three composite/targeted indexes, each
documented in the migration with the query it serves:

| Index | Why it exists |
|-------|---------------|
| `posts(status, published_at)` | The public listing filters `status = published` and orders by `published_at`. A composite index serves both the filter and the sort in one structure. |
| `comments(post_id, parent_id)` | Fetching top-level comments (`parent_id IS NULL`) and replies for a given post is the hottest comment query. |
| `post_likes(post_id)` | Like counts per post and milestone checks (10/50/100/500) scan by `post_id`. |

Unique constraints double as functional safeguards: `post_likes(post_id, user_id)` makes a
duplicate like physically impossible; `followers(follower_id, following_id)` does the same for
follows. The application layer (`firstOrCreate` / `syncWithoutDetaching`) and these
constraints reinforce each other.

## 4. Soft deletes

`users`, `posts`, and `comments` carry `deleted_at`. Restoring is supported for posts
(`PATCH /posts/{slug}/restore`). Deleting a parent comment cascade-soft-deletes its replies
in the same operation (asserted in `CommentTest`). Slug generation considers soft-deleted
rows so a restored post never collides with a slug taken after its deletion.

## 5. Migration integrity

`php artisan migrate` runs cleanly on a fresh database (a non-negotiable rule). Schema
migrations are ordered so foreign keys always reference already-created tables; the
index-only migration runs last (timestamp `...000099`). `migrate:fresh --seed` and
`migrate:refresh --seed` both complete without error and populate roles plus demo
users/posts/comments so the API is immediately usable.

## 6. Admin dashboard — single round-trip

`DashboardStatsService` issues one `DB::selectOne` with four correlated subqueries to return
total users, posts, comments, and likes — satisfying the "no N queries for N stats"
requirement.
