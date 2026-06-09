<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Post\CoverUploadRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Services\ImageService;
use App\Services\PostCacheService;
use Illuminate\Http\JsonResponse;

class PostCoverController extends Controller
{
    public function __construct(
        private readonly ImageService $images,
        private readonly PostCacheService $cache,
    ) {}

    /** POST /posts/{slug}/cover — upload or replace the cover image (owner only). */
    public function store(CoverUploadRequest $request, string $slug): PostResource
    {
        $post = Post::where('slug', $slug)->firstOrFail();
        $this->authorize('manageCover', $post);

        $post->cover_image_url = $this->images->storeCover($request->file('cover'), $post->cover_image_url);
        $post->save();

        $this->cache->onPostChanged($post->slug);

        return new PostResource($post->load(['author', 'categories', 'tags'])->loadCount(['likes', 'comments']));
    }

    /** DELETE /posts/{slug}/cover — remove the cover and delete the file. */
    public function destroy(string $slug): JsonResponse
    {
        $post = Post::where('slug', $slug)->firstOrFail();
        $this->authorize('manageCover', $post);

        $this->images->deleteByUrl($post->cover_image_url);
        $post->cover_image_url = null;
        $post->save();

        $this->cache->onPostChanged($post->slug);

        return response()->json(['message' => 'Cover image removed.']);
    }
}
