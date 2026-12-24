<?php

namespace Tests\Concerns;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

trait CreatesActors
{
    /**
     * Create a user holding exactly the given permissions.
     *
     * @param  array<int, string>  $permissions
     */
    protected function actorWithPermissions(array $permissions, string $roleName = 'actor'): User
    {
        $user = User::factory()->create();

        $role = Role::create([
            'name' => $roleName.'-'.Str::random(8),
            'display_name' => ucfirst($roleName),
        ]);

        foreach ($permissions as $permissionName) {
            $permission = Permission::firstOrCreate(
                ['name' => $permissionName],
                ['display_name' => $permissionName, 'module' => 'Testing'],
            );

            $role->givePermission($permission);
        }

        $user->assignRole($role);

        return $user;
    }
}
