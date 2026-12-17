<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view-products') || $user->can('manage-products');
    }

    public function view(User $user, Product $product): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('manage-products');
    }

    public function update(User $user, Product $product): bool
    {
        return $user->can('manage-products');
    }

    /**
     * "Delete" means deactivate (is_active = false) + soft delete — a product
     * with stock history is never hard-deleted (POS_DEVELOPMENT_PLAN.md §3.1).
     */
    public function delete(User $user, Product $product): bool
    {
        return $user->can('manage-products');
    }

    public function restore(User $user, Product $product): bool
    {
        return $user->can('manage-products');
    }

    public function forceDelete(User $user, Product $product): bool
    {
        return false;
    }
}
