<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Section C2 evidence: the post listing eager-loads its relations, so the
 * number of SQL queries stays flat as the number of posts grows. A naive
 * N+1 implementation would scale linearly with the row count.
 */
class PostIndexNPlusOneTest extends TestCase
{
    use RefreshDatabase;

    private function seedPosts(int $count): void
    {
        Post::factory()
            ->count($count)
            ->hasAttached(Category::factory()->count(2))
            ->hasAttached(Tag::factory()->count(3))
            ->create(['status' => Post::STATUS_PUBLISHED, 'published_at' => now()]);
    }

    private function countQueriesForIndex(): int
    {
        // Cold cache so the request actually touches the database.
        Cache::flush();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/v1/posts')->assertOk();

        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    }

    public function test_query_count_is_constant_regardless_of_post_volume(): void
    {
        $this->seedPosts(3);
        $few = $this->countQueriesForIndex();

        $this->seedPosts(15); // now 18 posts total
        $many = $this->countQueriesForIndex();

        // Eager loading => identical query count. Any growth signals N+1.
        $this->assertSame(
            $few,
            $many,
            "Query count grew from {$few} to {$many} — indicates an N+1 problem."
        );
    }
}
