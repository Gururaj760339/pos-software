<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * current_stock is intentionally NOT fillable: it is a cached/derived column
 * that must only ever be written by ProductService, inside the same DB
 * transaction as the stock_movements row that justifies the change (§3.1).
 */
#[Fillable([
    'category_id', 'name', 'sku', 'barcode', 'unit', 'cost_price',
    'selling_price', 'tax_rate', 'image_path', 'description',
    'reorder_level', 'is_active',
])]
class Product extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'current_stock' => 'decimal:3',
            'reorder_level' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Unit is locked once the product has any stock history (§0.1, §2.1).
     */
    public function hasStockHistory(): bool
    {
        return $this->stockMovements()->exists();
    }

    /**
     * "out" when stock is at or below zero, "low" when it is positive but at
     * or below the reorder level, otherwise "ok". StockController's
     * low/out filters use the same boundaries.
     */
    public function stockStatus(): string
    {
        $stock = (string) $this->current_stock;

        if (bccomp($stock, '0', 3) <= 0) {
            return 'out';
        }

        return bccomp($stock, (string) $this->reorder_level, 3) <= 0 ? 'low' : 'ok';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'sku', 'barcode', 'category_id', 'cost_price', 'selling_price', 'tax_rate', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
