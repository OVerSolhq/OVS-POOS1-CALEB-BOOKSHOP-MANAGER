<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Product;

class ProductPolicy
{
    /**
     * Can the user view the product catalogue?
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('products.view');
    }

    /**
     * Can the user view an individual product?
     */
    public function view(User $user, Product $product): bool
    {
        return $user->hasPermission('products.view');
    }

    /**
     * Can the user create products?
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('products.create');
    }

    /**
     * Can the user update a product?
     */
    public function update(User $user, Product $product): bool
    {
        return $user->hasPermission('products.update');
    }

    /**
     * Can the user archive a product?
     */
    public function archive(User $user, Product $product): bool
    {
        return $user->hasPermission('products.archive');
    }
}
