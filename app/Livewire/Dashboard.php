<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    /**
     * Total number of staff accounts on the system.
     */
    #[Computed]
    public function staffCount(): int
    {
        return User::query()->count();
    }

    /**
     * Number of accounts that have at least one role assigned.
     */
    #[Computed]
    public function assignedCount(): int
    {
        return User::query()->whereHas('roles')->count();
    }

    /**
     * Number of roles in the system.
     */
    #[Computed]
    public function roleCount(): int
    {
        return Role::query()->count();
    }

    /**
     * Number of permissions defined in the system.
     */
    #[Computed]
    public function permissionCount(): int
    {
        return Permission::query()->count();
    }

    /**
     * Number of distinct modules that permissions are grouped under.
     */
    #[Computed]
    public function moduleCount(): int
    {
        return Permission::query()
            ->distinct()
            ->count('module');
    }

    /**
     * Total number of audit records.
     */
    #[Computed]
    public function auditCount(): int
    {
        return AuditLog::query()->count();
    }

    /**
     * Number of audit records created today.
     */
    #[Computed]
    public function auditTodayCount(): int
    {
        return AuditLog::query()->whereDate('created_at', today())->count();
    }

    /**
     * Roles paired with the number of accounts holding them.
     *
     * @return Collection<int, Role>
     */
    #[Computed]
    public function rolesWithCounts()
    {
        return Role::query()
            ->withCount('users')
            ->withCount('permissions')
            ->orderByDesc('users_count')
            ->get();
    }

    /**
     * The most recent audit records.
     *
     * @return Collection<int, AuditLog>
     */
    #[Computed]
    public function recentActivity()
    {
        return AuditLog::query()
            ->with('user')
            ->latest()
            ->limit(6)
            ->get();
    }
}
