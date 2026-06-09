<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FeedController extends Controller
{
    /** GET /feed — published posts from followed authors, latest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $followingIds = $request->user()->following()->pluck('users.id');

        $posts = Post::query()
            ->published()
            ->whereIn('user_id', $followingIds)
            ->with(['author', 'categories', 'tags'])
            ->withCount(['likes', 'comments'])
            ->latest('published_at')
            ->paginate(10);

        return PostResource::collection($posts);
    }
}
