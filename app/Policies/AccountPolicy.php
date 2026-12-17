<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;

class AccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view-accounts') || $user->can('manage-accounts');
    }

    public function view(User $user, Account $account): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('manage-accounts');
    }

    public function update(User $user, Account $account): bool
    {
        return $user->can('manage-accounts');
    }

    /**
     * "Delete" means deactivate (is_active = false) + soft delete — an
     * account with ledger history is never hard-deleted (§3.1), mirroring
     * the Product deactivation pattern from Phase 2.
     */
    public function delete(User $user, Account $account): bool
    {
        return $user->can('manage-accounts');
    }

    public function restore(User $user, Account $account): bool
    {
        return $user->can('manage-accounts');
    }

    public function forceDelete(User $user, Account $account): bool
    {
        return false;
    }
}
