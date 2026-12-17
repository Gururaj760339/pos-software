<?php

namespace App\Policies;

use App\Models\AccountTransfer;
use App\Models\User;

/**
 * Transfers are gated to Admin/Manager only (POS_DEVELOPMENT_PLAN.md §7,
 * §5 Policy Pattern table): "only Admin/Manager can ... transfer funds."
 */
class AccountTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view-accounts') || $user->can('manage-accounts');
    }

    public function view(User $user, AccountTransfer $transfer): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('manage-accounts');
    }
}
