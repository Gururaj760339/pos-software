<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Thin, non-authoritative metadata for one adjustment (§0.1, §3.2.14).
 * Written once by StockAdjustmentService and never updated. Before/after
 * quantities are read only from the paired stock movement.
 */
#[Fillable(['product_id', 'user_id', 'type', 'quantity', 'reason'])]
class StockAdjustment extends Model
{
    const UPDATED_AT = null;

    public const REFERENCE_TYPE = 'StockAdjustment';

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function stockMovement(): HasOne
    {
        return $this->hasOne(StockMovement::class, 'reference_id')
            ->where('reference_type', self::REFERENCE_TYPE);
    }
}
