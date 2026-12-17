<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view-products') || $user->can('manage-products') || $user->can('manage-categories');
    }

    public function view(User $user, Category $category): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('manage-categories');
    }

    public function update(User $user, Category $category): bool
    {
        return $user->can('manage-categories');
    }

    public function delete(User $user, Category $category): bool
    {
        return $user->can('manage-categories');
    }
}
