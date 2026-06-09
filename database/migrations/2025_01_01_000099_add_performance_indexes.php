<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Section C2 — Query Optimisation.
 *
 * This migration contains ONLY index definitions, kept separate from the
 * schema migrations so the reasoning for each index lives in one place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            // The public listing filters on status = 'published' and orders by
            // published_at. A composite index lets MySQL satisfy the WHERE and the
            // ORDER BY from a single index without a filesort.
            $table->index(['status', 'published_at'], 'posts_status_published_at_index');
        });

        Schema::table('comments', function (Blueprint $table) {
            // Top-level comment listing filters post_id + parent_id IS NULL, and
            // reply lookups filter post_id + parent_id = X. This composite serves both.
            $table->index(['post_id', 'parent_id'], 'comments_post_id_parent_id_index');
        });

        Schema::table('post_likes', function (Blueprint $table) {
            // Like counts/aggregations group by post_id. Required explicitly by the spec.
            // (The unique(post_id, user_id) already covers post_id as its leftmost column,
            //  so this is spec-mandated rather than strictly necessary — documented here
            //  to make the trade-off visible.)
            $table->index('post_id', 'post_likes_post_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex('posts_status_published_at_index');
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->dropIndex('comments_post_id_parent_id_index');
        });

        Schema::table('post_likes', function (Blueprint $table) {
            $table->dropIndex('post_likes_post_id_index');
        });
    }
};
