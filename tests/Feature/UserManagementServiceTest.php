<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\AuditLog;
use App\Services\UserManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_user_and_records_audit_log(): void
    {
        $service = app(UserManagementService::class);

        $user = $service->create([
            'name' => 'Test Employee',
            'email' => 'employee@test.local',
            'password' => 'SecurePassword123!',
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'employee@test.local',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.created',
            'auditable_id' => $user->id,
        ]);

        $this->assertNotEquals(
            'SecurePassword123!',
            $user->fresh()->password
        );
    }

    public function test_it_updates_a_user_and_records_changes(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@test.local',
        ]);

        $service = app(UserManagementService::class);

        $result = $service->update($user, [
            'name' => 'New Name',
        ]);

        $this->assertTrue($result);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'New Name',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.updated',
            'auditable_id' => $user->id,
        ]);
    }

    public function test_it_does_not_audit_unchanged_user(): void
    {
        $user = User::factory()->create([
            'name' => 'Same Name',
        ]);

        $service = app(UserManagementService::class);

        $result = $service->update($user, [
            'name' => 'Same Name',
        ]);

        $this->assertFalse($result);

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.updated',
            'auditable_id' => $user->id,
        ]);
    }
}
