<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RBACSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Populate roles and permissions in the test database.
        $this->seed(RBACSeeder::class);
    }

    public function test_manager_can_access_audit_logs(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $user->assignRole('manager');

        $this->actingAs($user)
            ->get(route('audit-logs.index'))
            ->assertOk();
    }

    public function test_technical_admin_can_access_audit_logs(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $user->assignRole('technical_admin');

        $this->actingAs($user)
            ->get(route('audit-logs.index'))
            ->assertOk();
    }

    public function test_staff_cannot_access_audit_logs(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $user->assignRole('staff');

        $this->actingAs($user)
            ->get(route('audit-logs.index'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('audit-logs.index'))
            ->assertRedirect(route('login'));
    }
}
