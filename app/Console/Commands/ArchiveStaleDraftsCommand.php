<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Services\PostCacheService;
use Illuminate\Console\Command;

class ArchiveStaleDraftsCommand extends Command
{
    protected $signature = 'posts:archive-stale-drafts';

    protected $description = 'Archive posts left in draft for over 30 days and log a summary.';

    public function handle(PostCacheService $cache): int
    {
        $cutoff = now()->subDays(30);

        $stale = Post::query()
            ->where('status', Post::STATUS_DRAFT)
            ->where('updated_at', '<', $cutoff)
            ->get();

        $count = $stale->count();

        foreach ($stale as $post) {
            $post->update(['status' => Post::STATUS_ARCHIVED]);
        }

        if ($count > 0) {
            $cache->onPostChanged();
        }

        // Write a per-day summary log to storage/logs/archive_YYYY-MM-DD.log (Section B6).
        $logFile = storage_path('logs/archive_'.now()->format('Y-m-d').'.log');
        $summary = sprintf(
            '[%s] Archived %d stale draft(s) older than %s. IDs: [%s]%s',
            now()->toDateTimeString(),
            $count,
            $cutoff->toDateString(),
            $stale->pluck('id')->implode(', '),
            PHP_EOL,
        );
        @mkdir(dirname($logFile), 0775, true);
        file_put_contents($logFile, $summary, FILE_APPEND);

        $this->info("Archived {$count} stale draft(s).");

        return self::SUCCESS;
    }
}
