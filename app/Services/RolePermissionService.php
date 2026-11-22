<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class RolePermissionService
{
    public function __construct(
        protected AuditLogger $auditLogger
    ) {}

    /**
     * Assign permission to a role.
     */
    public function assign(Role $role, Permission|string $permission): bool
    {
        return DB::transaction(function () use ($role, $permission) {

            if (is_string($permission)) {
                $permission = Permission::where('name', $permission)
                    ->firstOrFail();
            }

            if ($role->hasPermission($permission->name)) {
                return false;
            }

            $role->givePermission($permission);

            $this->auditLogger->log(
                'permission.assigned',
                $role,
                [],
                [
                    'permission_id' => $permission->id,
                    'permission_name' => $permission->name,
                ]
            );

            return true;
        });
    }

    /**
     * Revoke permission from a role.
     */
    public function revoke(Role $role, Permission|string $permission): bool
    {
        return DB::transaction(function () use ($role, $permission) {

            if (is_string($permission)) {
                $permission = Permission::where('name', $permission)
                    ->firstOrFail();
            }

            if (! $role->hasPermission($permission->name)) {
                return false;
            }

            $role->revokePermission($permission);

            $this->auditLogger->log(
                'permission.revoked',
                $role,
                [
                    'permission_id' => $permission->id,
                    'permission_name' => $permission->name,
                ],
                []
            );

            return true;
        });
    }
}
