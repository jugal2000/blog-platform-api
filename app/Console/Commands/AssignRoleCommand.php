<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;

class AssignRoleCommand extends Command
{
    protected $signature = 'user:assign-role {email} {role}';

    protected $description = 'Assign a role to a user by email. Idempotent.';

    public function handle(): int
    {
        $email = $this->argument('email');
        $roleName = $this->argument('role');

        $valid = [Role::ADMIN, Role::EDITOR, Role::READER];
        if (! in_array($roleName, $valid, true)) {
            $this->error("Invalid role '{$roleName}'. Valid roles: ".implode(', ', $valid));

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();
        if (! $user) {
            $this->error("No user found with email '{$email}'.");

            return self::FAILURE;
        }

        $role = Role::firstOrCreate(['name' => $roleName]);

        // syncWithoutDetaching is idempotent — running twice changes nothing.
        $user->roles()->syncWithoutDetaching([$role->id]);

        $this->info("Role '{$roleName}' assigned to {$email}.");

        return self::SUCCESS;
    }
}
