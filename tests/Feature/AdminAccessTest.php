<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_reach_admin_dashboard(): void
    {
        // No token at all — auth:sanctum rejects before role check.
        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized(); // 401
    }

    public function test_reader_role_cannot_reach_admin_dashboard(): void
    {
        Sanctum::actingAs($this->reader());

        $this->getJson('/api/v1/admin/dashboard')->assertForbidden(); // 403
    }

    public function test_admin_can_reach_admin_dashboard(): void
    {
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }
}
