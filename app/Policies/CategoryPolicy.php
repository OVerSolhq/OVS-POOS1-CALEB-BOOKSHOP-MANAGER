<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    /**
     * Can the user browse the category tree?
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('products.view');
    }

    /**
     * Can the user view a single category?
     */
    public function view(User $user, Category $category): bool
    {
        return $user->hasPermission('products.view');
    }

    /**
     * Can the user create a category?
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('categories.manage');
    }

    /**
     * Can the user update a category?
     */
    public function update(User $user, Category $category): bool
    {
        return $user->hasPermission('categories.manage');
    }

    /**
     * Can the user delete a category?
     */
    public function delete(User $user, Category $category): bool
    {
        return $user->hasPermission('categories.manage');
    }
}
