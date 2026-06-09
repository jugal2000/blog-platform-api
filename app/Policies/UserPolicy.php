<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /** Only admins may delete user accounts (Section B1). */
    public function delete(User $user, User $target): bool
    {
        return $user->hasRole('admin');
    }
}
