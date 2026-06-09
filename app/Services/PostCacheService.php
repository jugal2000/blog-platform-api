<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Single home for all cache logic (Section C2 — "Do not scatter Cache:: calls
 * across controllers"). Controllers and other services depend on this class.
 *
 * Key naming convention (documented in the README):
 *   post:show:{slug}                              single post           TTL 60m
 *   posts:index:v{listVer}:{md5(filters)}         listing per filter    TTL 10m
 *   categories:list:v{catVer}                     category list+counts  TTL 60m
 *   search:v{searchVer}:{md5(q)}:p{page}          search results        TTL  5m
 *   top_posts                                     trending top-10       TTL 60m
 *
 * "Flush a whole namespace" is done by bumping an integer version counter
 * (the database cache driver has no tag support), so stale keys become
 * unreachable and expire on their own.
 */
class PostCacheService
{
    public const TTL_POST = 3600;        // 60 minutes

    public const TTL_LISTING = 600;      // 10 minutes

    public const TTL_CATEGORIES = 3600;  // 60 minutes

    public const TTL_SEARCH = 300;       // 5 minutes

    public const TTL_TOP_POSTS = 3600;   // 60 minutes

    public const KEY_TOP_POSTS = 'top_posts';

    private const VER_LISTINGS = 'posts:list:version';

    private const VER_CATEGORIES = 'categories:version';

    private const VER_SEARCH = 'search:version';

    // --- Single post ------------------------------------------------------

    public function postKey(string $slug): string
    {
        return "post:show:{$slug}";
    }

    public function rememberPost(string $slug, Closure $callback): mixed
    {
        return Cache::remember($this->postKey($slug), self::TTL_POST, $callback);
    }

    public function forgetPost(string $slug): void
    {
        Cache::forget($this->postKey($slug));
    }

    // --- Listings ---------------------------------------------------------

    public function listingKey(array $params): string
    {
        ksort($params);

        return 'posts:index:v'.$this->version(self::VER_LISTINGS).':'.md5(json_encode($params));
    }

    public function rememberListing(array $params, Closure $callback): mixed
    {
        return Cache::remember($this->listingKey($params), self::TTL_LISTING, $callback);
    }

    // --- Categories -------------------------------------------------------

    public function categoriesKey(): string
    {
        return 'categories:list:v'.$this->version(self::VER_CATEGORIES);
    }

    public function rememberCategories(Closure $callback): mixed
    {
        return Cache::remember($this->categoriesKey(), self::TTL_CATEGORIES, $callback);
    }

    // --- Search -----------------------------------------------------------

    public function searchKey(string $query, int $page): string
    {
        return 'search:v'.$this->version(self::VER_SEARCH).':'.md5($query).":p{$page}";
    }

    public function rememberSearch(string $query, int $page, Closure $callback): mixed
    {
        return Cache::remember($this->searchKey($query, $page), self::TTL_SEARCH, $callback);
    }

    // --- Trending ---------------------------------------------------------

    public function putTopPosts(mixed $value): void
    {
        Cache::put(self::KEY_TOP_POSTS, $value, self::TTL_TOP_POSTS);
    }

    public function getTopPosts(): mixed
    {
        return Cache::get(self::KEY_TOP_POSTS);
    }

    // --- Invalidation -----------------------------------------------------

    public function invalidatePostListings(): void
    {
        $this->bump(self::VER_LISTINGS);
    }

    public function invalidateCategories(): void
    {
        $this->bump(self::VER_CATEGORIES);
    }

    public function invalidateSearch(): void
    {
        $this->bump(self::VER_SEARCH);
    }

    /**
     * Called whenever a post is created, updated, or deleted.
     * Per spec: post change invalidates the single post, all listings,
     * the category counts, and the search cache.
     */
    public function onPostChanged(?string $slug = null): void
    {
        if ($slug !== null) {
            $this->forgetPost($slug);
        }
        $this->invalidatePostListings();
        $this->invalidateCategories();
        $this->invalidateSearch();
    }

    public function onCategoryChanged(): void
    {
        $this->invalidateCategories();
    }

    // --- Internals --------------------------------------------------------

    private function version(string $key): int
    {
        return (int) Cache::get($key, 1);
    }

    private function bump(string $key): void
    {
        // Cache::increment requires the key to exist; seed it first.
        if (! Cache::has($key)) {
            Cache::forever($key, 1);
        }
        Cache::increment($key);
    }
}
