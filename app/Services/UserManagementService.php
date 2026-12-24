<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserManagementService
{
    public function __construct(
        protected AuditLogger $auditLogger
    ) {}

    /**
     * Create a user account and record the action.
     */
    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data) {

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $this->auditLogger->log(
                'user.created',
                $user,
                [],
                [
                    'name' => $user->name,
                    'email' => $user->email,
                ]
            );

            return $user;
        });
    }

    /**
     * Update user details and record the changes.
     */
    /**
     * @param  array{name?: string, email?: string}  $data
     */
    public function update(User $user, array $data): bool
    {
        return DB::transaction(function () use ($user, $data) {

            // Only allow ordinary account details to be updated here.
            $attributes = array_intersect_key(
                $data,
                array_flip(['name', 'email'])
            );

            if (empty($attributes)) {
                return false;
            }

            $oldValues = $user->only(array_keys($attributes));

            $user->fill($attributes);

            // Avoid unnecessary updates and audit records.
            if (! $user->isDirty()) {
                return false;
            }

            $newValues = $user->only(array_keys($attributes));

            $user->save();

            $this->auditLogger->log(
                'user.updated',
                $user,
                $oldValues,
                $newValues
            );

            return true;
        });
    }
}
