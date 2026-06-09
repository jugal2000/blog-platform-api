<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Create a user with the given role names; verified by default. */
    protected function makeUser(array $roles = [], bool $verified = true): User
    {
        $user = $verified
            ? User::factory()->create()
            : User::factory()->unverified()->create();

        foreach ($roles as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName]);
            $user->roles()->syncWithoutDetaching([$role->id]);
        }

        return $user->load('roles');
    }

    protected function reader(bool $verified = true): User
    {
        return $this->makeUser([Role::READER], $verified);
    }

    protected function editor(): User
    {
        return $this->makeUser([Role::READER, Role::EDITOR]);
    }

    protected function admin(): User
    {
        return $this->makeUser([Role::READER, Role::ADMIN]);
    }
}
