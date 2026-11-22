<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\RolePermissionService;
use App\Services\UserRoleService;
use Database\Seeders\RBACSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacAuditTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Create an authenticated administrator.
     */

    /**
     * Create an authenticated administrator.
     */
    private function createActor(): User
    {
        // Seed the system roles and permissions.
        $this->seed(RBACSeeder::class);

        $actor = User::factory()->create();

        // Give the test administrator the technical_admin role.
        $technicalAdmin = Role::where(
            'name',
            'technical_admin'
        )->firstOrFail();

        $actor->assignRole($technicalAdmin);

        $this->actingAs($actor);

        return $actor;
    }


    /**
     * Test role assignment and audit recording.
     */
    public function test_role_assignment_creates_audit_log(): void
    {
        $actor = $this->createActor();

        $target = User::factory()->create();

        $role = Role::where('name', 'manager')->firstOrFail();
        $result = app(UserRoleService::class)
            ->assign($target, $role);

        $this->assertTrue($result);
        $this->assertTrue($target->fresh()->hasRole($role));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $actor->id,
            'action' => 'role.assigned',
            'auditable_type' => User::class,
            'auditable_id' => $target->id,
        ]);

        $log = AuditLog::where('action', 'role.assigned')->first();

        $this->assertEquals($role->id, $log->new_values['role_id']);
    }

    /**
     * Test role removal and audit recording.
     */
    public function test_role_removal_creates_audit_log(): void
    {
        $actor = $this->createActor();

        $target = User::factory()->create();

        $role = Role::where('name', 'staff')->firstOrFail();

        $target->assignRole($role);

        $result = app(UserRoleService::class)
            ->remove($target, $role);

        $this->assertTrue($result);
        $this->assertFalse($target->fresh()->hasRole($role));

        $log = AuditLog::where('action', 'role.removed')->first();

        $this->assertNotNull($log);
        $this->assertEquals($actor->id, $log->user_id);
        $this->assertEquals($role->id, $log->old_values['role_id']);
    }

    /**
     * Test permission assignment and audit recording.
     */
    public function test_permission_assignment_creates_audit_log(): void
    {
        $actor = $this->createActor();

        $role = Role::where('name', 'manager')->firstOrFail();  

        // $permission = Permission::create([
        //     'name' => 'products.create',
        //     'display_name' => 'Create Products',
        //     'module' => 'Products',
        // ]);
       
        $permission = Permission::where(
            'name',
            'permissions.assign'
        )->firstOrFail();

        $result = app(RolePermissionService::class)
            ->assign($role, $permission);

        $this->assertTrue($result);

        $this->assertTrue($role->fresh()->hasPermission('permissions.assign'));
        $log = AuditLog::where('action', 'permission.assigned')->first();

        $this->assertNotNull($log);
        $this->assertEquals($actor->id, $log->user_id);
        $this->assertEquals($role->id, $log->auditable_id);
        $this->assertEquals(
            $permission->id,
            $log->new_values['permission_id']
        );
    }

    /**
     * Test permission revocation and audit recording.
     */
    public function test_permission_revocation_creates_audit_log(): void
    {
        $actor = $this->createActor();

        $role = Role::where('name', 'staff')->firstOrFail();

        // $permission = Permission::create([
        //     'name' => 'inventory.view',
        //     'display_name' => 'View Inventory',
        //     'module' => 'Inventory',
        // ]);

        $permission = Permission::where(
            'name',
            'inventory.view'
        )->firstOrFail();

        $role->givePermission($permission);

        $result = app(RolePermissionService::class)
            ->revoke($role, $permission);

        $this->assertTrue($result);
        $this->assertFalse(
            $role->fresh()->hasPermission('inventory.view')
        );

        $log = AuditLog::where('action', 'permission.revoked')->first();

        $this->assertNotNull($log);
        $this->assertEquals($actor->id, $log->user_id);
        $this->assertEquals(
            $permission->id,
            $log->old_values['permission_id']
        );
    }

    /**
     * Duplicate role assignment should not create another audit log.
     */
    public function test_duplicate_role_assignment_does_not_create_audit_log(): void
    {
        $this->createActor();

        $target = User::factory()->create();

        $role = Role::where('name', 'staff')->firstOrFail();

        $service = app(UserRoleService::class);

        $firstResult = $service->assign($target, $role);
        $secondResult = $service->assign($target, $role);

        $this->assertTrue($firstResult);
        $this->assertFalse($secondResult);

        $this->assertDatabaseCount('audit_logs', 1);
    }

    /**
     * Removing a role that isn't assigned should not create an audit log.
     */
    public function test_removing_unassigned_role_does_not_create_audit_log(): void
    {
        $this->createActor();

        $target = User::factory()->create();

        $role = Role::where('name', 'manager')->firstOrFail();
        
        $result = app(UserRoleService::class)
            ->remove($target, $role);

        $this->assertFalse($result);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
