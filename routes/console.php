<?php

use App\Console\Commands\ArchiveStaleDraftsCommand;
use App\Console\Commands\RecalculateTopPostsCommand;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled Tasks (Section B6)
|--------------------------------------------------------------------------
| In Laravel 12 the scheduler is defined here rather than in a Kernel.
*/

// Daily at midnight: archive drafts older than 30 days and log a summary.
Schedule::command(ArchiveStaleDraftsCommand::class)
    ->dailyAt('00:00')
    ->withoutOverlapping()
    ->name('archive-stale-drafts');

// Hourly: recompute the top 10 most-liked published posts into cache (TTL 1h).
Schedule::command(RecalculateTopPostsCommand::class)
    ->hourly()
    ->withoutOverlapping()
    ->name('recalculate-top-posts');
