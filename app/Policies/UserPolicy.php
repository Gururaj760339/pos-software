<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view-users') || $user->can('manage-users');
    }

    public function view(User $user, User $target): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('manage-users');
    }

    public function update(User $user, User $target): bool
    {
        return $user->can('manage-users');
    }

    /**
     * "Delete" here means deactivate (is_active = false) + soft delete —
     * this system never hard-deletes a user row (POS_DEVELOPMENT_PLAN.md §3.1).
     * An admin may never deactivate their own account (self-lockout guard).
     */
    public function delete(User $user, User $target): bool
    {
        return $user->can('manage-users') && $user->isNot($target);
    }

    public function restore(User $user, User $target): bool
    {
        return $user->can('manage-users');
    }

    public function forceDelete(User $user, User $target): bool
    {
        return false;
    }
}
