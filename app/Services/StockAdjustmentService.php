<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Support\Quantity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Stock Adjustment workflow (POS_DEVELOPMENT_PLAN.md §6.6). The thin
 * stock_adjustments row, its paired stock_movements row, and the
 * products.current_stock update are written in one transaction, under a
 * lock on the product row, so they can never disagree. All quantity math
 * is bcmath on decimal strings.
 */
class StockAdjustmentService
{
    public const TYPES = ['increase', 'decrease'];

    /**
     * `$data` keys: product_id, type (increase|decrease), quantity, reason.
     */
    public function adjust(array $data): StockAdjustment
    {
        $productId = (int) ($data['product_id'] ?? 0);
        $type = $this->validatedType($data['type'] ?? null);
        $quantity = $this->normalizedQuantity($data['quantity'] ?? null);
        $reason = $this->validatedReason($data['reason'] ?? null);

        return DB::transaction(function () use ($productId, $type, $quantity, $reason) {
            $product = Product::whereKey($productId)->lockForUpdate()->first();

            if (! $product || ! $product->is_active) {
                throw ValidationException::withMessages([
                    'product_id' => ['This product is not available for stock adjustment.'],
                ]);
            }

            $before = (string) $product->current_stock;
            $change = $type === 'increase' ? $quantity : bcsub('0', $quantity, Quantity::SCALE);
            $after = bcadd($before, $change, Quantity::SCALE);

            if (bccomp($after, '0', Quantity::SCALE) < 0 && ! Setting::allowsNegativeStock()) {
                throw ValidationException::withMessages([
                    'quantity' => ["This adjustment would take stock below zero (current stock: {$before})."],
                ]);
            }

            if (! Quantity::fitsColumn($after)) {
                throw ValidationException::withMessages([
                    'quantity' => ['This adjustment would exceed the maximum stock quantity that can be stored.'],
                ]);
            }

            $adjustment = StockAdjustment::create([
                'product_id' => $product->id,
                'user_id' => auth()->id(),
                'type' => $type,
                'quantity' => $quantity,
                'reason' => $reason,
            ]);

            StockMovement::create([
                'product_id' => $product->id,
                'type' => 'adjustment_'.$type,
                'quantity_before' => $before,
                'quantity_change' => $change,
                'quantity_after' => $after,
                'reference_type' => StockAdjustment::REFERENCE_TYPE,
                'reference_id' => $adjustment->id,
                'reason' => $reason,
                'user_id' => auth()->id(),
            ]);

            $product->current_stock = $after;
            $product->save();

            activity()->causedBy(auth()->user())->performedOn($adjustment)->log('stock_adjusted');

            return $adjustment;
        }, 3);
    }

    private function validatedType(mixed $type): string
    {
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages([
                'type' => ['The adjustment type must be increase or decrease.'],
            ]);
        }

        return $type;
    }

    /**
     * Rejects (never rounds) anything that is not a positive quantity with
     * at most three decimal places.
     */
    private function normalizedQuantity(mixed $value): string
    {
        try {
            $quantity = Quantity::normalize($value);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'quantity' => ['The quantity must be a positive number with at most three decimal places.'],
            ]);
        }

        if (bccomp($quantity, '0', Quantity::SCALE) <= 0) {
            throw ValidationException::withMessages([
                'quantity' => ['The quantity must be greater than zero.'],
            ]);
        }

        return $quantity;
    }

    private function validatedReason(mixed $reason): string
    {
        $reason = is_string($reason) ? trim($reason) : '';

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => ['A reason is required for every stock adjustment.'],
            ]);
        }

        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages([
                'reason' => ['The reason may not be longer than 255 characters.'],
            ]);
        }

        return $reason;
    }
}
