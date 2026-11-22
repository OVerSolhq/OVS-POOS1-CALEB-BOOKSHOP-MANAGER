<?php

namespace App\Policies;

use App\Models\AuditLog;
use App\Models\User;

class AuditLogPolicy
{
    /**
     * Can the user view the audit history?
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('audit.view');
    }

    /**
     * Can the user view an individual audit record?
     */
    public function view(User $user, AuditLog $auditLog): bool
    {
        return $user->hasPermission('audit.view');
    }

    /**
     * Audit records cannot be created through ordinary CRUD operations.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Audit records cannot be modified.
     */
    public function update(User $user, AuditLog $auditLog): bool
    {
        return false;
    }

    /**
     * Audit records cannot be deleted.
     */
    public function delete(User $user, AuditLog $auditLog): bool
    {
        return false;
    }

    public function restore(User $user, AuditLog $auditLog): bool
    {
        return false;
    }

    public function forceDelete(User $user, AuditLog $auditLog): bool
    {
        return false;
    }
}
