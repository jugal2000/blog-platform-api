<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PostManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_to_create_a_post_is_rejected(): void
    {
        $response = $this->postJson('/api/v1/posts', [
            'title' => 'Hello World',
            'body' => 'Some body',
        ]);

        $response->assertStatus(401);
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_authenticated_user_creates_a_post_with_valid_data(): void
    {
        Sanctum::actingAs($this->reader());

        $response = $this->postJson('/api/v1/posts', [
            'title' => 'My First Post',
            'body' => '<p>Hello</p>',
            'status' => 'published',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => ['id', 'title', 'slug', 'body', 'status', 'author', 'likes_count', 'comments_count'],
            ])
            ->assertJsonPath('data.slug', 'my-first-post');

        $this->assertDatabaseHas('posts', [
            'title' => 'My First Post',
            'status' => 'published',
        ]);
    }

    public function test_post_creation_with_missing_required_fields_fails_validation(): void
    {
        Sanctum::actingAs($this->reader());

        $response = $this->postJson('/api/v1/posts', []);

        $response->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['title', 'body']]);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_user_a_cannot_update_user_bs_post(): void
    {
        $owner = $this->reader();
        $post = Post::factory()->for($owner, 'author')->create(['title' => 'Original Title']);

        Sanctum::actingAs($this->reader()); // a different user

        $response = $this->putJson("/api/v1/posts/{$post->slug}", [
            'title' => 'Hacked Title',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseHas('posts', [
            'id' => $post->id,
            'title' => 'Original Title',
        ]);
    }

    public function test_soft_delete_then_restore_a_post(): void
    {
        $owner = $this->reader();
        $post = Post::factory()->for($owner, 'author')->create(['status' => 'published']);

        Sanctum::actingAs($owner);

        // Visible before delete.
        $this->getJson('/api/v1/posts')->assertJsonFragment(['slug' => $post->slug]);

        // Delete -> hidden from listing.
        $this->deleteJson("/api/v1/posts/{$post->slug}")->assertOk();
        $this->assertSoftDeleted('posts', ['id' => $post->id]);
        $this->getJson('/api/v1/posts')->assertJsonMissing(['slug' => $post->slug]);

        // Restore -> reappears.
        $this->patchJson("/api/v1/posts/{$post->slug}/restore")->assertOk();
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'deleted_at' => null]);
        $this->getJson('/api/v1/posts')->assertJsonFragment(['slug' => $post->slug]);
    }
}
