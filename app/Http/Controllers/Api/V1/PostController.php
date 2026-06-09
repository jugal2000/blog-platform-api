<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Post\StorePostRequest;
use App\Http\Requests\Post\UpdatePostRequest;
use App\Http\Requests\Post\UpdatePostStatusRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Models\PostLike;
use App\Models\Tag;
use App\Notifications\LikeMilestoneNotification;
use App\Notifications\PostPublishedNotification;
use App\Services\PostCacheService;
use App\Services\SlugGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PostController extends Controller
{
    /** Eager-load set reused everywhere to guarantee zero N+1 (Section C2). */
    private const WITH = ['author', 'categories', 'tags'];

    private const WITH_COUNT = ['likes', 'comments'];

    private const MILESTONES = [10, 50, 100, 500];

    public function __construct(
        private readonly PostCacheService $cache,
        private readonly SlugGenerator $slugger,
    ) {}

    /** GET /posts — published posts, paginated 10, filterable + sortable. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $params = [
            'category' => $request->query('category'),
            'tag' => $request->query('tag'),
            'sort' => $request->query('sort', 'latest'),
            'page' => (int) $request->query('page', 1),
        ];

        $posts = $this->cache->rememberListing($params, function () use ($params) {
            $query = Post::query()
                ->published()
                ->with(self::WITH)
                ->withCount(self::WITH_COUNT);

            if ($params['category']) {
                $query->whereHas('categories', fn ($q) => $q->where('slug', $params['category']));
            }

            if ($params['tag']) {
                $query->whereHas('tags', fn ($q) => $q->where('slug', $params['tag']));
            }

            $this->applySort($query, $params['sort']);

            return $query->paginate(10)->withQueryString();
        });

        return PostResource::collection($posts);
    }

    /** POST /posts — create; verified-email enforced by middleware. */
    public function store(StorePostRequest $request): JsonResponse
    {
        $this->authorize('create', Post::class);

        $status = $request->input('status', Post::STATUS_DRAFT);

        $post = new Post([
            'title' => $request->input('title'),
            'body' => $request->input('body'),
            'status' => $status,
            'slug' => $this->slugger->generate($request->input('title')),
        ]);
        $post->user_id = $request->user()->id;

        if ($status === Post::STATUS_PUBLISHED) {
            $post->published_at = now();
        }
        $post->save();

        $this->syncRelations($post, $request);

        if ($post->status === Post::STATUS_PUBLISHED) {
            $this->notifyFollowersOfPublish($post);
        }

        $this->cache->onPostChanged();

        return (new PostResource($post->load(self::WITH)->loadCount(self::WITH_COUNT)))
            ->response()
            ->setStatusCode(201);
    }

    /** GET /posts/{slug} — single post; increments views atomically. */
    public function show(Request $request, string $slug): PostResource
    {
        // Atomic view increment on every request (does NOT bust the cache —
        // the stored counter stays accurate while the body is served from cache).
        Post::where('slug', $slug)->published()->increment('views');

        $post = $this->cache->rememberPost($slug, function () use ($slug) {
            return Post::query()
                ->where('slug', $slug)
                ->published()
                ->with(self::WITH)
                ->withCount(self::WITH_COUNT)
                ->first();
        });

        if (! $post) {
            // Allow the owner/editor/admin to view their own non-published post.
            $post = Post::where('slug', $slug)
                ->with(self::WITH)->withCount(self::WITH_COUNT)->firstOrFail();

            $user = $request->user();
            abort_unless($user && ($user->id === $post->user_id || $user->hasRole('editor') || $user->hasRole('admin')), 404);
        }

        return new PostResource($post);
    }

    /** PUT /posts/{slug} — owner (or editor/admin) only. */
    public function update(UpdatePostRequest $request, string $slug): PostResource
    {
        $post = Post::where('slug', $slug)->firstOrFail();
        $this->authorize('update', $post);

        $post->fill($request->safe()->only('title', 'body'));
        $post->save();

        $this->syncRelations($post, $request);

        $this->cache->onPostChanged($post->slug);

        return new PostResource($post->load(self::WITH)->loadCount(self::WITH_COUNT));
    }

    /** DELETE /posts/{slug} — soft delete; owner or admin (editor too). */
    public function destroy(string $slug): JsonResponse
    {
        $post = Post::where('slug', $slug)->firstOrFail();
        $this->authorize('delete', $post);

        $post->delete();
        $this->cache->onPostChanged($post->slug);

        return response()->json(['message' => 'Post deleted.']);
    }

    /** PATCH /posts/{slug}/restore — restore a soft-deleted post. */
    public function restore(string $slug): PostResource
    {
        $post = Post::withTrashed()->where('slug', $slug)->firstOrFail();
        $this->authorize('restore', $post);

        $post->restore();
        $this->cache->onPostChanged($post->slug);

        return new PostResource($post->load(self::WITH)->loadCount(self::WITH_COUNT));
    }

    /** PATCH /posts/{slug}/status — owner only; enforced transitions. */
    public function updateStatus(UpdatePostStatusRequest $request, string $slug): PostResource
    {
        $post = Post::where('slug', $slug)->firstOrFail();
        $this->authorize('manageStatus', $post);

        $target = $request->input('status');
        $allowed = [
            Post::STATUS_DRAFT => [Post::STATUS_PUBLISHED],
            Post::STATUS_PUBLISHED => [Post::STATUS_ARCHIVED],
            Post::STATUS_ARCHIVED => [],
        ];

        if (! in_array($target, $allowed[$post->status] ?? [], true)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot transition from {$post->status} to {$target}."],
            ]);
        }

        $post->status = $target;
        if ($target === Post::STATUS_PUBLISHED) {
            $post->published_at = now();
        }
        $post->save();

        if ($target === Post::STATUS_PUBLISHED) {
            $this->notifyFollowersOfPublish($post);
        }

        $this->cache->onPostChanged($post->slug);

        return new PostResource($post->load(self::WITH)->loadCount(self::WITH_COUNT));
    }

    /** POST /posts/{slug}/like — idempotent toggle. */
    public function toggleLike(Request $request, string $slug): JsonResponse
    {
        $post = Post::where('slug', $slug)->firstOrFail();
        $userId = $request->user()->id;

        $existing = PostLike::where('post_id', $post->id)->where('user_id', $userId)->first();

        if ($existing) {
            $existing->delete();
            $liked = false;
        } else {
            // firstOrCreate guards against the unique constraint — liking twice = one row.
            PostLike::firstOrCreate(['post_id' => $post->id, 'user_id' => $userId]);
            $liked = true;
        }

        $count = PostLike::where('post_id', $post->id)->count();

        if ($liked && in_array($count, self::MILESTONES, true)) {
            $post->author->notify(new LikeMilestoneNotification($post, $count));
        }

        // Like counts affect most-liked ordering, so refresh listing/post caches.
        $this->cache->onPostChanged($post->slug);

        return response()->json([
            'liked' => $liked,
            'likes_count' => $count,
        ]);
    }

    /** GET /posts/trending — cached top-10 most-liked; DB fallback on miss. */
    public function trending(): AnonymousResourceCollection
    {
        $posts = $this->cache->getTopPosts();

        if ($posts === null) {
            $posts = Post::query()
                ->published()
                ->with(self::WITH)
                ->withCount(self::WITH_COUNT)
                ->orderByDesc('likes_count')
                ->limit(10)
                ->get();

            $this->cache->putTopPosts($posts);
        }

        return PostResource::collection($posts);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function applySort($query, ?string $sort): void
    {
        match ($sort) {
            'oldest' => $query->orderBy('published_at'),
            'most-viewed' => $query->orderByDesc('views'),
            'most-liked' => $query->withCount('likes')->orderByDesc('likes_count'),
            default => $query->orderByDesc('published_at'), // latest
        };
    }

    private function syncRelations(Post $post, Request $request): void
    {
        if ($request->has('category_ids')) {
            $post->categories()->sync($request->input('category_ids', []));
        }

        if ($request->has('tags')) {
            $tagIds = collect($request->input('tags', []))
                ->filter()
                ->map(fn (string $name) => Tag::firstOrCreate(
                    ['slug' => Str::slug($name)],
                    ['name' => $name],
                )->id)
                ->all();

            $post->tags()->sync($tagIds);
        }
    }

    private function notifyFollowersOfPublish(Post $post): void
    {
        $post->loadMissing('author');
        // Chunked to avoid loading every follower into memory at once.
        $post->author->followers()->select('users.id')->chunk(500, function ($followers) use ($post) {
            foreach ($followers as $follower) {
                $follower->notify(new PostPublishedNotification($post));
            }
        });
    }
}
