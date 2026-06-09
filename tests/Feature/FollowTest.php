<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FollowTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_follow_themselves(): void
    {
        $user = $this->reader();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/users/{$user->id}/follow")
            ->assertStatus(422)
            ->assertJsonValidationErrors('user');

        // No self-referential row was written.
        $this->assertDatabaseMissing('followers', [
            'follower_id' => $user->id,
            'following_id' => $user->id,
        ]);
    }

    public function test_following_is_a_toggle(): void
    {
        $me = $this->reader();
        $other = $this->reader();

        Sanctum::actingAs($me);

        // Follow.
        $this->postJson("/api/v1/users/{$other->id}/follow")
            ->assertOk()
            ->assertJsonPath('following', true);

        $this->assertDatabaseHas('followers', [
            'follower_id' => $me->id,
            'following_id' => $other->id,
        ]);

        // Unfollow.
        $this->postJson("/api/v1/users/{$other->id}/follow")
            ->assertOk()
            ->assertJsonPath('following', false);

        $this->assertDatabaseMissing('followers', [
            'follower_id' => $me->id,
            'following_id' => $other->id,
        ]);
    }
}
