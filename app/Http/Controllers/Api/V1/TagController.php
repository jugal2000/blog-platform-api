<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Http\Resources\TagResource;
use App\Models\Tag;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TagController extends Controller
{
    /** GET /tags — all tags with a published post_count. */
    public function index(): AnonymousResourceCollection
    {
        $tags = Tag::query()
            ->withCount(['posts' => fn ($q) => $q->published()])
            ->orderBy('name')
            ->get();

        return TagResource::collection($tags);
    }

    /** GET /tags/{slug} — published posts with this tag, paginated. */
    public function show(Tag $tag): AnonymousResourceCollection
    {
        $posts = $tag->posts()
            ->published()
            ->with(['author', 'categories', 'tags'])
            ->withCount(['likes', 'comments'])
            ->latest('published_at')
            ->paginate(10);

        return PostResource::collection($posts);
    }
}
