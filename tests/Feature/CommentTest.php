<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_comment_can_be_edited_within_the_15_minute_window(): void
    {
        $user = $this->reader();
        $post = Post::factory()->create();
        $comment = Comment::factory()->for($post)->for($user, 'author')->create(['body' => 'original']);

        Sanctum::actingAs($user);

        $this->putJson("/api/v1/comments/{$comment->id}", ['body' => 'edited'])
            ->assertOk()
            ->assertJsonPath('data.body', 'edited');
    }

    public function test_comment_cannot_be_edited_after_the_15_minute_window(): void
    {
        $user = $this->reader();
        $post = Post::factory()->create();
        $comment = Comment::factory()->for($post)->for($user, 'author')->stale()->create(['body' => 'original']);

        Sanctum::actingAs($user);

        $this->putJson("/api/v1/comments/{$comment->id}", ['body' => 'too late'])
            ->assertStatus(403);

        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'original']);
    }

    public function test_deleting_a_parent_comment_cascades_to_replies(): void
    {
        $user = $this->reader();
        $post = Post::factory()->create();
        $parent = Comment::factory()->for($post)->for($user, 'author')->create();
        $reply1 = Comment::factory()->for($post)->for($user, 'author')->create(['parent_id' => $parent->id]);
        $reply2 = Comment::factory()->for($post)->for($user, 'author')->create(['parent_id' => $parent->id]);

        Sanctum::actingAs($user);

        $this->deleteJson("/api/v1/comments/{$parent->id}")->assertOk();

        $this->assertSoftDeleted('comments', ['id' => $parent->id]);
        $this->assertSoftDeleted('comments', ['id' => $reply1->id]);
        $this->assertSoftDeleted('comments', ['id' => $reply2->id]);
    }

    public function test_cannot_reply_to_a_reply(): void
    {
        $user = $this->reader();
        $post = Post::factory()->create();
        $parent = Comment::factory()->for($post)->for($user, 'author')->create();
        $reply = Comment::factory()->for($post)->for($user, 'author')->create(['parent_id' => $parent->id]);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/posts/{$post->slug}/comments/{$reply->id}/reply", ['body' => 'nested'])
            ->assertStatus(422);
    }

    public function test_user_a_cannot_delete_user_bs_comment(): void
    {
        $owner = $this->reader();
        $post = Post::factory()->create();
        $comment = Comment::factory()->for($post)->for($owner, 'author')->create();

        Sanctum::actingAs($this->reader()); // a different non-admin user

        $this->deleteJson("/api/v1/comments/{$comment->id}")->assertStatus(403);
        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'deleted_at' => null]);
    }

    public function test_admin_can_delete_another_users_comment(): void
    {
        $owner = $this->reader();
        $post = Post::factory()->create();
        $comment = Comment::factory()->for($post)->for($owner, 'author')->create();

        Sanctum::actingAs($this->admin()); // admin bypass via Gate::before

        $this->deleteJson("/api/v1/comments/{$comment->id}")->assertOk();
        $this->assertSoftDeleted('comments', ['id' => $comment->id]);
    }
}
