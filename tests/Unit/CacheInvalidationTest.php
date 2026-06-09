<?php

namespace Tests\Unit;

use App\Services\PostCacheService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CacheInvalidationTest extends TestCase
{
    public function test_changing_a_post_forgets_that_post_key(): void
    {
        $service = new PostCacheService;

        // Spy on the cache layer; assert the exact per-post key is flushed.
        Cache::spy();

        $service->onPostChanged('my-slug');

        Cache::shouldHaveReceived('forget')->with('post:show:my-slug')->once();
    }

    public function test_changing_a_post_bumps_listing_and_search_versions(): void
    {
        $service = new PostCacheService;

        // Versioned namespaces: a change must move every dependent key.
        $listingBefore = $service->listingKey(['page' => 1]);
        $categoriesBefore = $service->categoriesKey();
        $searchBefore = $service->searchKey('q', 1);

        $service->onPostChanged('my-slug');

        $this->assertNotSame($listingBefore, $service->listingKey(['page' => 1]));
        $this->assertNotSame($categoriesBefore, $service->categoriesKey());
        $this->assertNotSame($searchBefore, $service->searchKey('q', 1));
    }

    public function test_stale_listing_entry_becomes_unreachable_after_invalidation(): void
    {
        $service = new PostCacheService;

        // Prime a listing entry.
        $value = $service->rememberListing(['page' => 1], fn () => 'cached-payload');
        $this->assertSame('cached-payload', $value);

        $oldKey = $service->listingKey(['page' => 1]);
        $this->assertTrue(Cache::has($oldKey));

        // After a post change the version bumps, so the old key is no longer consulted.
        $service->onPostChanged();

        $newKey = $service->listingKey(['page' => 1]);
        $this->assertNotSame($oldKey, $newKey);
        $this->assertFalse(Cache::has($newKey));

        // A fresh callback runs because the namespace moved.
        $fresh = $service->rememberListing(['page' => 1], fn () => 'fresh-payload');
        $this->assertSame('fresh-payload', $fresh);
    }
}
