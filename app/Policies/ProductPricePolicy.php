<?php

namespace App\Policies;

use App\Models\ProductPrice;
use App\Models\User;

class ProductPricePolicy
{
    /**
     * Can the user browse prices?
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('products.view');
    }

    /**
     * Can the user view a single price?
     */
    public function view(User $user, ProductPrice $price): bool
    {
        return $user->hasPermission('products.view');
    }

    /**
     * Can the user set a new price?
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('prices.manage');
    }

    /**
     * Can the user change a price?
     */
    public function manage(User $user, ProductPrice $price): bool
    {
        return $user->hasPermission('prices.manage');
    }

    /**
     * Price history is never edited or deleted.
     */
    public function update(User $user, ProductPrice $price): bool
    {
        return false;
    }

    public function delete(User $user, ProductPrice $price): bool
    {
        return false;
    }
}
