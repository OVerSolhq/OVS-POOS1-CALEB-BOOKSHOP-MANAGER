<?php

namespace App\Policies;

use App\Models\StockMovement;
use App\Models\User;

class StockMovementPolicy
{
    /**
     * Can the user view the inventory ledger?
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('inventory.view');
    }

    /**
     * Can the user view a single movement?
     */
    public function view(User $user, StockMovement $movement): bool
    {
        return $user->hasPermission('inventory.view_movements');
    }

    /**
     * Can the user receive stock into the ledger?
     */
    public function receive(User $user): bool
    {
        return $user->hasPermission('inventory.receive');
    }

    /**
     * Can the user adjust stock?
     */
    public function adjust(User $user): bool
    {
        return $user->hasPermission('inventory.adjust');
    }

    /**
     * Can the user read the full movement history?
     */
    public function viewMovements(User $user): bool
    {
        return $user->hasPermission('inventory.view_movements');
    }

    /**
     * Movements are written by the inventory service, never by hand.
     */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StockMovement $movement): bool
    {
        return false;
    }

    public function delete(User $user, StockMovement $movement): bool
    {
        return false;
    }
}
