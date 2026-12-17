<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The authoritative, append-only cash-flow ledger (§3.1, §3.2.7). Rows are
 * written exactly once by AccountService/AccountTransferService and are
 * never updated or deleted afterward — matching the stock_movements
 * pattern from Phase 2.
 */
#[Fillable([
    'account_id', 'type', 'amount', 'balance_after', 'description',
    'reference_type', 'reference_id', 'account_transfer_id', 'transfer_leg',
    'user_id', 'transaction_date',
])]
class AccountTransaction extends Model
{
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'transaction_date' => 'date',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function accountTransfer(): BelongsTo
    {
        return $this->belongsTo(AccountTransfer::class);
    }
}
