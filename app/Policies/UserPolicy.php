<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('users.view');
    }

    public function view(User $user, User $model): bool
    {
        return $user->hasPermission('users.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('users.create');
    }

    public function update(User $user, User $model): bool
    {
        return $user->hasPermission('users.update');
    }

    /**
     * Authorize assigning a role.
     */
    public function assignRole(
        User $actor,
        User $target,
        Role $role
    ): bool {
        if ($actor->is($target)) {
            return false;
        }

        if ($role->name === 'staff') {
            return $actor->hasPermission('users.create')
                || $actor->hasPermission('roles.manage');
        }

        return $actor->hasPermission('roles.manage');
    }

    /**
     * Authorize removing a role.
     */
    public function removeRole(
        User $actor,
        User $target,
        Role $role
    ): bool {
        if ($actor->is($target)) {
            return false;
        }

        if ($role->name === 'technical_admin') {
            return $actor->hasPermission('roles.manage')
                && User::whereHas('roles', function ($query) {
                    $query->where('roles.name', 'technical_admin');
                })->count() > 1;
        }

        if ($role->name === 'staff') {
            return $actor->hasPermission('users.create')
                || $actor->hasPermission('roles.manage');
        }

        return $actor->hasPermission('roles.manage');
    }

    public function delete(User $user, User $model): bool
    {
        return false;
    }

    public function restore(User $user, User $model): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }
}
