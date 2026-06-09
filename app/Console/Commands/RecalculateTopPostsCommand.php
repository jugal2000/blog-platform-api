<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Services\PostCacheService;
use Illuminate\Console\Command;

class RecalculateTopPostsCommand extends Command
{
    protected $signature = 'posts:recalculate-top';

    protected $description = 'Recalculate the top 10 most-liked published posts and cache them (TTL 1h).';

    public function handle(PostCacheService $cache): int
    {
        $top = Post::query()
            ->published()
            ->with(['author', 'categories', 'tags'])
            ->withCount(['likes', 'comments'])
            ->orderByDesc('likes_count')
            ->limit(10)
            ->get();

        $cache->putTopPosts($top);

        $this->info('Cached top '.$top->count().' most-liked posts.');

        return self::SUCCESS;
    }
}
