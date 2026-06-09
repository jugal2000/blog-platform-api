<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Services\PostCacheService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SearchController extends Controller
{
    public function __construct(private readonly PostCacheService $cache) {}

    /** GET /search?q={term} — search published posts (Laravel Scout, db driver). */
    public function index(SearchRequest $request): AnonymousResourceCollection
    {
        $term = trim($request->input('q'));
        $page = (int) $request->query('page', 1);

        // Cache for 5 minutes keyed on the query string (+ page). Invalidated on
        // any post change via PostCacheService::onPostChanged().
        $results = $this->cache->rememberSearch($term, $page, function () use ($term) {
            $paginator = Post::search($term)
                ->where('status', Post::STATUS_PUBLISHED)
                ->query(fn ($q) => $q->with(['author', 'categories', 'tags'])->withCount(['likes', 'comments']))
                ->paginate(10);

            // Add the highlighted_title field (wrap the matched term in <mark>).
            $paginator->getCollection()->transform(function (Post $post) use ($term) {
                $post->highlighted_title = $this->highlight($post->title, $term);

                return $post;
            });

            return $paginator;
        });

        return PostResource::collection($results);
    }

    private function highlight(string $text, string $term): string
    {
        if ($term === '') {
            return $text;
        }

        return preg_replace(
            '/('.preg_quote($term, '/').')/i',
            '<mark>$1</mark>',
            $text
        );
    }
}
