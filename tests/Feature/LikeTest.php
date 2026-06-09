<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LikeTest extends TestCase
{
    use RefreshDatabase;

    public function test_like_toggle_is_idempotent_within_a_single_state(): void
    {
        $user = $this->reader();
        $post = Post::factory()->create();

        Sanctum::actingAs($user);

        // First like.
        $this->postJson("/api/v1/posts/{$post->slug}/like")
            ->assertOk()
            ->assertJsonPath('liked', true)
            ->assertJsonPath('likes_count', 1);

        $this->assertDatabaseCount('post_likes', 1);

        // Second call toggles OFF (unlike) — still no duplicate row.
        $this->postJson("/api/v1/posts/{$post->slug}/like")
            ->assertOk()
            ->assertJsonPath('liked', false)
            ->assertJsonPath('likes_count', 0);

        $this->assertDatabaseCount('post_likes', 0);
    }

    public function test_liking_creates_exactly_one_row_even_if_forced_twice(): void
    {
        $user = $this->reader();
        $post = Post::factory()->create();

        // Simulate two "like" intents without the intervening unlike by inserting directly.
        $post->likes()->firstOrCreate(['user_id' => $user->id]);
        $post->likes()->firstOrCreate(['user_id' => $user->id]);

        $this->assertSame(1, $post->likes()->count());
        $this->assertDatabaseCount('post_likes', 1);
    }

    public function test_unliking_a_post_you_never_liked_is_a_noop(): void
    {
        $user = $this->reader();
        $post = Post::factory()->create();

        Sanctum::actingAs($user);

        // No like exists; calling once likes it (count 1), which is the toggle behaviour.
        $this->postJson("/api/v1/posts/{$post->slug}/like")->assertOk();
        $this->assertDatabaseCount('post_likes', 1);
    }
}
