<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Aggregate stats for the admin dashboard (Section B1 / C2).
 *
 * Computed in a SINGLE database round-trip using correlated subqueries —
 * no "N queries for N stats".
 */
class DashboardStatsService
{
    public function stats(): array
    {
        $row = DB::selectOne('
            SELECT
                (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL)     AS total_users,
                (SELECT COUNT(*) FROM posts WHERE deleted_at IS NULL)     AS total_posts,
                (SELECT COUNT(*) FROM comments WHERE deleted_at IS NULL)  AS total_comments,
                (SELECT COUNT(*) FROM post_likes)                         AS total_likes
        ');

        return [
            'total_users' => (int) $row->total_users,
            'total_posts' => (int) $row->total_posts,
            'total_comments' => (int) $row->total_comments,
            'total_likes' => (int) $row->total_likes,
        ];
    }
}
