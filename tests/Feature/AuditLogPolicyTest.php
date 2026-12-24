<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuditLogPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(
        string $roleName,
        array $permissions
    ): User {
        $user = User::factory()->create();

        $role = Role::create([
            'name' => $roleName,
            'display_name' => ucfirst($roleName),
        ]);

        foreach ($permissions as $permissionName) {
            $permission = Permission::create([
                'name' => $permissionName,
                'display_name' => $permissionName,
                'module' => 'Governance',
            ]);

            $role->givePermission($permission);
        }

        $user->assignRole($role);

        return $user;
    }

    public function test_manager_can_view_audit_logs(): void
    {
        $manager = $this->createUserWithRole(
            'manager',
            ['audit.view']
        );

        $this->assertTrue(
            Gate::forUser($manager)->allows('viewAny', AuditLog::class)
        );
    }

    public function test_staff_cannot_view_audit_logs(): void
    {
        $staff = $this->createUserWithRole(
            'staff',
            []
        );

        $this->assertFalse(
            Gate::forUser($staff)->allows('viewAny', AuditLog::class)
        );
    }

    public function test_technical_admin_can_view_audit_logs(): void
    {
        $admin = $this->createUserWithRole(
            'technical_admin',
            ['audit.view']
        );

        $this->assertTrue(
            Gate::forUser($admin)->allows('viewAny', AuditLog::class)
        );
    }

    public function test_users_cannot_update_or_delete_audit_logs(): void
    {
        $manager = $this->createUserWithRole(
            'manager',
            ['audit.view']
        );

        $auditLog = new AuditLog;

        $this->assertFalse(
            Gate::forUser($manager)->allows('update', $auditLog)
        );

        $this->assertFalse(
            Gate::forUser($manager)->allows('delete', $auditLog)
        );
    }
}
