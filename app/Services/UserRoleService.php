<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UserRoleService
{
    public function __construct(
        protected AuditLogger $auditLogger
    ) {}

    /**
     * Assign a role and record the action.
     */
    public function assign(User $user, Role|string $role): bool
    {
        if (is_string($role)) {
            $role = Role::where('name', $role)->firstOrFail();
        }

        Gate::authorize('assignRole', [$user, $role]);

        return DB::transaction(function () use ($user, $role) {

            if ($user->hasRole($role)) {
                return false;
            }

            $user->assignRole($role);

            $this->auditLogger->log(
                'role.assigned',
                $user,
                [],
                [
                    'role_id' => $role->id,
                    'role_name' => $role->name,
                ]
            );

            return true;
        });
    }

    /**
     * Remove a role and record the action.
     */
    public function remove(User $user, Role|string $role): bool
    {
        if (is_string($role)) {
            $role = Role::where('name', $role)->firstOrFail();
        }

        Gate::authorize('removeRole', [$user, $role]);

        return DB::transaction(function () use ($user, $role) {

            if (! $user->hasRole($role)) {
                return false;
            }

            $user->removeRole($role);

            $this->auditLogger->log(
                'role.removed',
                $user,
                [
                    'role_id' => $role->id,
                    'role_name' => $role->name,
                ],
                []
            );

            return true;
        });
    }
}
