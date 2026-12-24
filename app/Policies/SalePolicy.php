<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    /**
     * Can the user browse sales?
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('sales.view');
    }

    /**
     * Can the user view a single sale?
     */
    public function view(User $user, Sale $sale): bool
    {
        return $user->hasPermission('sales.view');
    }

    /**
     * Can the user record a walk-in sale?
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('sales.record_walk_in');
    }

    /**
     * Can the user record a sale against an order?
     */
    public function recordOrder(User $user): bool
    {
        return $user->hasPermission('orders.process');
    }

    /**
     * Can the user refund a completed sale?
     */
    public function refund(User $user, Sale $sale): bool
    {
        return $user->hasPermission('sales.refund');
    }

    /**
     * Can the user void a sale?
     */
    public function voidSale(User $user, Sale $sale): bool
    {
        return $user->hasPermission('sales.void');
    }

    /**
     * Completed sales are never edited or deleted.
     */
    public function update(User $user, Sale $sale): bool
    {
        return false;
    }

    public function delete(User $user, Sale $sale): bool
    {
        return false;
    }
}
