<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\PostResource;
use App\Models\Category;
use App\Models\Post;
use App\Services\PostCacheService;
use App\Services\SlugGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    public function __construct(
        private readonly PostCacheService $cache,
        private readonly SlugGenerator $slugger,
    ) {}

    /** GET /categories — all categories with a published post_count (cached 1h). */
    public function index(): AnonymousResourceCollection
    {
        $categories = $this->cache->rememberCategories(function () {
            return Category::query()
                ->withCount(['posts' => fn ($q) => $q->published()])
                ->orderBy('name')
                ->get();
        });

        return CategoryResource::collection($categories);
    }

    /** POST /categories — admin only (authorised in the FormRequest). */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = Category::create([
            'name' => $request->input('name'),
            'slug' => $this->slugger->generate($request->input('name'), 'categories'),
        ]);

        $this->cache->onCategoryChanged();

        return (new CategoryResource($category))->response()->setStatusCode(201);
    }

    /** GET /categories/{slug} — published posts in this category, paginated. */
    public function show(Category $category): AnonymousResourceCollection
    {
        $posts = $category->posts()
            ->published()
            ->with(['author', 'categories', 'tags'])
            ->withCount(['likes', 'comments'])
            ->latest('published_at')
            ->paginate(10);

        return PostResource::collection($posts);
    }
}
