<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Final Integrity Fixes §2: a product can have at most one
 * `opening_stock` stock_movements row, enforced by a database-level unique
 * constraint on the `opening_stock_guard` generated column — not merely by
 * application logic.
 */
class OpeningStockDatabaseGuardTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        return Product::factory()->create();
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    private function movementData(Product $product, User $user, array $overrides = []): array
    {
        return array_merge([
            'product_id' => $product->id,
            'type' => 'opening_stock',
            'quantity_before' => 0,
            'quantity_change' => 10,
            'quantity_after' => 10,
            'reference_type' => 'ProductOpeningStock',
            'reference_id' => $product->id,
            'user_id' => $user->id,
        ], $overrides);
    }

    public function test_a_second_opening_stock_movement_for_the_same_product_is_rejected_by_the_database(): void
    {
        $product = $this->product();
        $user = $this->user();

        StockMovement::create($this->movementData($product, $user));

        $this->expectException(QueryException::class);

        try {
            StockMovement::create($this->movementData($product, $user));
        } finally {
            $this->assertSame(1, StockMovement::where('product_id', $product->id)
                ->where('type', 'opening_stock')
                ->count());
        }
    }

    public function test_opening_stock_movements_for_different_products_do_not_collide(): void
    {
        $user = $this->user();
        $productA = $this->product();
        $productB = $this->product();

        StockMovement::create($this->movementData($productA, $user));
        StockMovement::create($this->movementData($productB, $user));

        $this->assertSame(1, StockMovement::where('product_id', $productA->id)->count());
        $this->assertSame(1, StockMovement::where('product_id', $productB->id)->count());
    }

    public function test_multiple_non_opening_stock_movements_for_the_same_product_remain_valid(): void
    {
        $product = $this->product();
        $user = $this->user();

        StockMovement::create($this->movementData($product, $user, [
            'type' => 'opening_stock',
        ]));

        StockMovement::create($this->movementData($product, $user, [
            'type' => 'sale',
            'quantity_before' => 10,
            'quantity_change' => -2,
            'quantity_after' => 8,
            'reference_type' => 'Sale',
            'reference_id' => 1,
        ]));

        StockMovement::create($this->movementData($product, $user, [
            'type' => 'adjustment_increase',
            'quantity_before' => 8,
            'quantity_change' => 5,
            'quantity_after' => 13,
            'reference_type' => null,
            'reference_id' => null,
        ]));

        StockMovement::create($this->movementData($product, $user, [
            'type' => 'sale',
            'quantity_before' => 13,
            'quantity_change' => -1,
            'quantity_after' => 12,
            'reference_type' => 'Sale',
            'reference_id' => 2,
        ]));

        $this->assertSame(4, StockMovement::where('product_id', $product->id)->count());
        $this->assertSame(3, StockMovement::where('product_id', $product->id)
            ->where('type', '!=', 'opening_stock')
            ->count());
    }

    public function test_the_opening_stock_guard_column_is_null_for_non_opening_stock_rows(): void
    {
        $product = $this->product();
        $user = $this->user();

        $movement = StockMovement::create($this->movementData($product, $user, [
            'type' => 'sale',
            'reference_type' => 'Sale',
            'reference_id' => 1,
        ]));

        $this->assertNull(
            \Illuminate\Support\Facades\DB::table('stock_movements')->where('id', $movement->id)->value('opening_stock_guard')
        );
    }

    public function test_existing_stock_movement_records_are_not_altered_by_the_schema_change(): void
    {
        $product = $this->product();
        $user = $this->user();

        $movement = StockMovement::create($this->movementData($product, $user));
        $original = $movement->only(['id', 'product_id', 'type', 'quantity_before', 'quantity_change', 'quantity_after', 'reference_type', 'reference_id', 'user_id']);

        $movement->refresh();

        foreach ($original as $key => $value) {
            $this->assertEquals($value, $movement->{$key}, "Column {$key} should be unchanged.");
        }
    }
}
