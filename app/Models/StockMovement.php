<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The authoritative, append-only stock ledger (§3.1, §3.2.5).
 * Rows are written exactly once by ProductService/StockAdjustmentService
 * and are never updated or deleted afterward.
 */
#[Fillable([
    'product_id', 'type', 'quantity_before', 'quantity_change', 'quantity_after',
    'reference_type', 'reference_id', 'reason', 'user_id',
])]
class StockMovement extends Model
{
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'quantity_before' => 'decimal:3',
            'quantity_change' => 'decimal:3',
            'quantity_after' => 'decimal:3',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
