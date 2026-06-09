<?php

namespace App\Policies;

use App\Models\User;

class CategoryPolicy
{
    /** Categories are admin-managed (covered by Gate::before; explicit for clarity). */
    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }
}
