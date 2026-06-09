<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\SlugGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SlugGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private function seedPost(string $slug): void
    {
        // Posts need a valid author; reuse one user for every seeded row so the
        // foreign-key constraint is satisfied.
        $userId = User::query()->value('id') ?? User::factory()->create()->id;

        DB::table('posts')->insert([
            'user_id' => $userId,
            'title' => $slug,
            'slug' => $slug,
            'body' => 'x',
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_first_use_returns_the_bare_slug(): void
    {
        $this->assertSame('hello', (new SlugGenerator)->generate('Hello'));
    }

    public function test_collision_appends_incrementing_suffix(): void
    {
        $gen = new SlugGenerator;

        $this->seedPost('hello');
        $this->assertSame('hello-2', $gen->generate('Hello'));

        $this->seedPost('hello-2');
        $this->assertSame('hello-3', $gen->generate('Hello'));

        $this->seedPost('hello-3');
        $this->assertSame('hello-4', $gen->generate('Hello'));
    }

    public function test_ignore_id_lets_a_row_keep_its_own_slug(): void
    {
        $this->seedPost('hello');
        $id = DB::table('posts')->where('slug', 'hello')->value('id');

        // Updating the same row should not bump to hello-2.
        $this->assertSame('hello', (new SlugGenerator)->generate('Hello', ignoreId: $id));
    }

    public function test_empty_input_falls_back_to_post(): void
    {
        $this->assertSame('post', (new SlugGenerator)->generate('!!!'));
    }
}
