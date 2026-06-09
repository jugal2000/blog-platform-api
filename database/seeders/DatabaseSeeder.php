<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\PostLike;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        $admin = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@blog.test',
        ]);
        $admin->roles()->sync(Role::whereIn('name', [Role::ADMIN, Role::READER])->pluck('id'));

        $editor = User::factory()->create([
            'name' => 'Editor User',
            'email' => 'editor@blog.test',
        ]);
        $editor->roles()->sync(Role::whereIn('name', [Role::EDITOR, Role::READER])->pluck('id'));

        $reader = User::factory()->create([
            'name' => 'Reader User',
            'email' => 'reader@blog.test',
        ]);
        $reader->roles()->sync(Role::where('name', Role::READER)->pluck('id'));

        // A pool of ordinary readers.
        $users = User::factory(7)->create();
        $readerRoleId = Role::where('name', Role::READER)->value('id');
        foreach ($users as $u) {
            $u->roles()->sync([$readerRoleId]);
        }
        $authors = $users->concat([$admin, $editor]);

        $categories = Category::factory(6)->create();
        $tags = Tag::factory(12)->create();

        // Published posts with categories, tags, comments, replies, and likes.
        Post::factory(25)
            ->recycle($authors)
            ->create()
            ->each(function (Post $post) use ($categories, $tags, $users) {
                $post->categories()->sync($categories->random(rand(1, 2))->pluck('id'));
                $post->tags()->sync($tags->random(rand(1, 3))->pluck('id'));

                // Top-level comments + one level of replies.
                Comment::factory(rand(0, 4))
                    ->recycle($users)
                    ->for($post)
                    ->create()
                    ->each(function (Comment $parent) use ($post, $users) {
                        Comment::factory(rand(0, 2))
                            ->recycle($users)
                            ->for($post)
                            ->create(['parent_id' => $parent->id]);
                    });

                // Unique likes from a random subset of users.
                $users->random(rand(0, $users->count()))->each(function (User $user) use ($post) {
                    PostLike::firstOrCreate(['post_id' => $post->id, 'user_id' => $user->id]);
                });
            });

        // A couple of drafts and an archived post for status coverage.
        Post::factory(3)->draft()->recycle($authors)->create();
        Post::factory(2)->archived()->recycle($authors)->create();

        // Follow graph: everyone follows the editor and admin.
        foreach ($users as $u) {
            $u->following()->syncWithoutDetaching([$editor->id, $admin->id]);
        }

        $this->command->info('Seed complete. Login with admin@blog.test / editor@blog.test / reader@blog.test (password: "password").');
    }
}
