<?php

namespace App\Policies;

use App\Models\Post;
use App\Models\User;

/**
 * Admins bypass every check via Gate::before (registered in AppServiceProvider).
 * These methods therefore describe non-admin permissions.
 */
class PostPolicy
{
    /** Any authenticated (verified) user may create their own post. */
    public function create(User $user): bool
    {
        return true;
    }

    /** Owner, or an editor (who may manage any post — Section B1). */
    public function update(User $user, Post $post): bool
    {
        return $user->id === $post->user_id || $user->hasRole('editor');
    }

    /** Owner or editor; admins covered by Gate::before (Section A3 / B1). */
    public function delete(User $user, Post $post): bool
    {
        return $user->id === $post->user_id || $user->hasRole('editor');
    }

    public function restore(User $user, Post $post): bool
    {
        return $user->id === $post->user_id || $user->hasRole('editor');
    }

    /** Status transitions are owner-only (Section A3). */
    public function manageStatus(User $user, Post $post): bool
    {
        return $user->id === $post->user_id;
    }

    /** Cover image upload/remove is owner-only (Section B5). */
    public function manageCover(User $user, Post $post): bool
    {
        return $user->id === $post->user_id;
    }
}
