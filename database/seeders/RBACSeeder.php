<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RBACSeeder extends Seeder
{
    public function run(): void
    {
        // Create initial system roles
        $roles = [
            [
                'name' => 'manager',
                'display_name' => 'Manager',
                'description' => 'Manages bookshop operations.',
            ],
            [
                'name' => 'staff',
                'display_name' => 'Staff',
                'description' => 'Handles daily bookshop operations.',
            ],
            [
                'name' => 'technical_admin',
                'display_name' => 'Technical Administrator',
                'description' => 'Manages technical aspects of the application.',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['name' => $role['name']],
                $role
            );
        }

        // Permissions

        $permissions = [
            // Catalogue
            ['name' => 'products.view', 'display_name' => 'View Products', 'module' => 'Catalogue'],
            ['name' => 'products.create', 'display_name' => 'Create Products', 'module' => 'Catalogue'],
            ['name' => 'products.update', 'display_name' => 'Update Products', 'module' => 'Catalogue'],
            ['name' => 'products.archive', 'display_name' => 'Archive Products', 'module' => 'Catalogue'],
            ['name' => 'categories.manage', 'display_name' => 'Manage Categories', 'module' => 'Catalogue'],
            ['name' => 'prices.manage', 'display_name' => 'Manage Prices', 'module' => 'Catalogue'],

            // Inventory
            ['name' => 'inventory.view', 'display_name' => 'View Inventory', 'module' => 'Inventory'],
            ['name' => 'inventory.receive', 'display_name' => 'Receive Stock', 'module' => 'Inventory'],
            ['name' => 'inventory.adjust', 'display_name' => 'Adjust Stock', 'module' => 'Inventory'],
            ['name' => 'inventory.view_movements', 'display_name' => 'View Stock Movements', 'module' => 'Inventory'],

            // Reservations
            ['name' => 'reservations.view', 'display_name' => 'View Reservations', 'module' => 'Reservations'],
            ['name' => 'reservations.create', 'display_name' => 'Reserve Stock', 'module' => 'Reservations'],
            ['name' => 'reservations.release', 'display_name' => 'Release Reservations', 'module' => 'Reservations'],

            // Orders
            ['name' => 'orders.view', 'display_name' => 'View Orders', 'module' => 'Orders'],
            ['name' => 'orders.process', 'display_name' => 'Process Orders', 'module' => 'Orders'],
            ['name' => 'orders.collect', 'display_name' => 'Verify Collections', 'module' => 'Orders'],

            // Sales
            ['name' => 'sales.view', 'display_name' => 'View Sales', 'module' => 'Sales'],
            ['name' => 'sales.record_walk_in', 'display_name' => 'Record Walk-in Sales', 'module' => 'Sales'],
            ['name' => 'sales.refund', 'display_name' => 'Refund Sales', 'module' => 'Sales'],
            ['name' => 'sales.void', 'display_name' => 'Void Sales', 'module' => 'Sales'],

            // User Management
            ['name' => 'users.view', 'display_name' => 'View Users', 'module' => 'Administration'],
            ['name' => 'users.create', 'display_name' => 'Create Users', 'module' => 'Administration'],
            ['name' => 'users.update', 'display_name' => 'Update Users', 'module' => 'Administration'],

            // Access Control
            ['name' => 'roles.manage', 'display_name' => 'Manage Roles', 'module' => 'Administration'],
            ['name' => 'permissions.assign', 'display_name' => 'Assign Permissions', 'module' => 'Administration'],

            // Governance
            ['name' => 'audit.view', 'display_name' => 'View Audit Logs', 'module' => 'Governance'],
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['name' => $permission['name']],
                $permission
            );
        }

        // Define permissions assigned to each role.
        $rolePermissions = [
            'manager' => [
                // Catalogue
                'products.view',
                'products.create',
                'products.update',
                'products.archive',
                'categories.manage',
                'prices.manage',

                // user management
                'users.view',
                'users.create',
                'users.update',

                // Inventory
                'inventory.view',
                'inventory.receive',
                'inventory.adjust',
                'inventory.view_movements',

                // Orders
                'orders.view',
                'orders.process',
                'orders.collect',

                // Sales
                'sales.view',
                'sales.record_walk_in',
                'sales.refund',
                'sales.void',

                // Reservations
                'reservations.view',
                'reservations.create',
                'reservations.release',

                // Governance
                'audit.view',
            ],

            'staff' => [
                // Catalogue
                'products.view',

                // Inventory
                'inventory.view',
                'inventory.receive',
                'inventory.view_movements',

                // Orders
                'orders.view',
                'orders.process',
                'orders.collect',

                // Sales
                'sales.view',
                'sales.record_walk_in',

                // Reservations
                'reservations.view',
                'reservations.create',
            ],

            'technical_admin' => [
                // Catalogue
                'products.view',

                // Administration
                'users.view',
                'users.create',
                'users.update',
                'roles.manage',
                'permissions.assign',

                // Governance
                'audit.view',
            ],
        ];

        // Assign permissions to roles without removing
        // any existing assignments.
        foreach ($rolePermissions as $roleName => $permissionNames) {
            $role = Role::where('name', $roleName)->firstOrFail();

            $permissions = Permission::whereIn(
                'name',
                $permissionNames
            )->pluck('id')->all();

            if (count($permissions) !== count($permissionNames)) {
                throw new \RuntimeException(
                    "Some permissions are missing for role: {$roleName}"
                );
            }

            $role->permissions()->syncWithoutDetaching($permissions);
        }

    }
}
