<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use App\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RbacAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Create a user with a role and permissions.
     */
    private function createUserWithPermissions(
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
                'module' => 'Testing',
            ]);

            $role->givePermission($permission);
        }

        $user->assignRole($role);

        return $user;
    }

    /**
     * Manager can create products.
     */
    public function test_manager_can_create_products(): void
    {
        $manager = $this->createUserWithPermissions(
            'manager',
            ['products.create']
        );

        $this->assertTrue(
            Gate::forUser($manager)->allows(
                'permission',
                'products.create'
            )
        );
    }

    /**
     * Staff cannot create products.
     */
    public function test_staff_cannot_create_products(): void
    {
        $staff = $this->createUserWithPermissions(
            'staff',
            ['products.view']
        );

        $this->assertFalse(
            Gate::forUser($staff)->allows(
                'permission',
                'products.create'
            )
        );
    }

    /**
     * Technical administrator can view products
     * but cannot create them.
     */
    public function test_technical_admin_has_correct_permissions(): void
    {
        $admin = $this->createUserWithPermissions(
            'technical_admin',
            ['products.view']
        );

        $this->assertTrue(
            $admin->hasPermission('products.view')
        );

        $this->assertFalse(
            $admin->hasPermission('products.create')
        );
    }

    /**
     * Guest cannot access protected resources.
     */
    public function test_guest_cannot_access_protected_route(): void
    {
        $response = $this->get('/rbac-test');

        $response->assertRedirect('/login');
    }
}
