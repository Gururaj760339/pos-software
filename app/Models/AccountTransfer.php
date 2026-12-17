<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Genuinely append-only (§0.1, §3.2.8): written exactly once, in full, at
 * creation. No column on this model is ever updated after that single
 * insert — there is no "later" write path at all, not even for a
 * correction, which is why this model deliberately has no update-oriented
 * methods or mutators.
 */
#[Fillable([
    'from_account_id', 'to_account_id', 'amount', 'description',
    'idempotency_key', 'request_fingerprint', 'user_id', 'transfer_date',
])]
class AccountTransfer extends Model
{
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'transfer_date' => 'date',
        ];
    }

    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(AccountTransaction::class);
    }
}
