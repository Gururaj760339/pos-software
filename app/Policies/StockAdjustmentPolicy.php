<?php

namespace App\Policies;

use App\Models\StockAdjustment;
use App\Models\User;

/**
 * Gates the stock views and the adjustment workflow (§5 Policy Pattern,
 * §7). Adjusting stock is Admin/Manager only; Cashier holds neither
 * permission. There is no update/delete: adjustments are append-only.
 */
class StockAdjustmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view-stock') || $user->can('manage-stock');
    }

    public function view(User $user, StockAdjustment $adjustment): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('manage-stock');
    }
}
