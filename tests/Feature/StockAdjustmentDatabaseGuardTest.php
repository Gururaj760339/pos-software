<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 4: "one adjustment produces exactly one stock movement" (§3.3) is
 * enforced by a unique index on the stock_adjustment_guard generated
 * column, not only by StockAdjustmentService. Duplicates are attempted with
 * raw inserts so the database itself is what is being tested.
 */
class StockAdjustmentDatabaseGuardTest extends TestCase
{
    use RefreshDatabase;

    private function movement(Product $product, User $user, array $overrides = []): array
    {
        return array_merge([
            'product_id' => $product->id,
            'type' => 'adjustment_increase',
            'quantity_before' => '0.000',
            'quantity_change' => '1.000',
            'quantity_after' => '1.000',
            'reference_type' => 'StockAdjustment',
            'reference_id' => 1,
            'reason' => 'Test',
            'user_id' => $user->id,
        ], $overrides);
    }

    private function adjustmentRow(Product $product, User $user): int
    {
        return DB::table('stock_adjustments')->insertGetId([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'type' => 'increase',
            'quantity' => '1.000',
            'reason' => 'Test',
        ]);
    }

    public function test_a_second_movement_for_the_same_adjustment_is_rejected_by_the_database(): void
    {
        $product = Product::factory()->create();
        $user = User::factory()->create();
        $adjustmentId = $this->adjustmentRow($product, $user);

        DB::table('stock_movements')->insert($this->movement($product, $user, ['reference_id' => $adjustmentId]));

        try {
            DB::table('stock_movements')->insert($this->movement($product, $user, ['reference_id' => $adjustmentId]));
            $this->fail('Expected the database to reject a second movement for one adjustment.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertStringContainsString('stock_adjustment_guard', (string) $e->index);
        }

        $this->assertSame(1, StockMovement::where('reference_type', 'StockAdjustment')->where('reference_id', $adjustmentId)->count());
    }

    public function test_movements_for_different_adjustments_do_not_collide(): void
    {
        $product = Product::factory()->create();
        $user = User::factory()->create();

        DB::table('stock_movements')->insert($this->movement($product, $user, ['reference_id' => $this->adjustmentRow($product, $user)]));
        DB::table('stock_movements')->insert($this->movement($product, $user, ['reference_id' => $this->adjustmentRow($product, $user)]));

        $this->assertSame(2, StockMovement::where('reference_type', 'StockAdjustment')->count());
    }

    public function test_other_reference_types_sharing_a_reference_id_are_unaffected(): void
    {
        $product = Product::factory()->create();
        $user = User::factory()->create();

        foreach (['Sale', 'Sale', 'Purchase', 'SaleVoidReversal'] as $type) {
            DB::table('stock_movements')->insert($this->movement($product, $user, [
                'type' => 'sale',
                'reference_type' => $type,
                'reference_id' => 7,
            ]));
        }

        DB::table('stock_movements')->insert($this->movement($product, $user, ['reference_type' => null, 'reference_id' => null]));

        $this->assertSame(5, StockMovement::where('product_id', $product->id)->count());
    }

    public function test_the_guard_column_is_the_adjustment_id_for_adjustment_rows_and_null_otherwise(): void
    {
        $product = Product::factory()->create();
        $user = User::factory()->create();
        $adjustmentId = $this->adjustmentRow($product, $user);

        $adjustmentMovement = DB::table('stock_movements')->insertGetId($this->movement($product, $user, ['reference_id' => $adjustmentId]));
        $saleMovement = DB::table('stock_movements')->insertGetId($this->movement($product, $user, ['type' => 'sale', 'reference_type' => 'Sale', 'reference_id' => 3]));

        $this->assertSame($adjustmentId, (int) DB::table('stock_movements')->where('id', $adjustmentMovement)->value('stock_adjustment_guard'));
        $this->assertNull(DB::table('stock_movements')->where('id', $saleMovement)->value('stock_adjustment_guard'));
    }

    public function test_the_schema_has_the_guard_and_the_adjustment_foreign_keys(): void
    {
        $movements = DB::select('SHOW CREATE TABLE stock_movements')[0]->{'Create Table'};
        $this->assertMatchesRegularExpression('/`stock_adjustment_guard` bigint unsigned GENERATED ALWAYS AS .+ STORED/', $movements);
        $this->assertStringContainsString('UNIQUE KEY `stock_movements_stock_adjustment_guard_unique` (`stock_adjustment_guard`)', $movements);
        $this->assertStringContainsString('UNIQUE KEY `stock_movements_opening_stock_guard_unique`', $movements);

        $adjustments = DB::select('SHOW CREATE TABLE stock_adjustments')[0]->{'Create Table'};
        $this->assertStringContainsString('`quantity` decimal(12,3) NOT NULL', $adjustments);
        $this->assertStringContainsString("enum('increase','decrease')", $adjustments);
        $this->assertMatchesRegularExpression('/FOREIGN KEY \(`product_id`\) REFERENCES `products` \(`id`\) ON DELETE RESTRICT/', $adjustments);
        $this->assertMatchesRegularExpression('/FOREIGN KEY \(`user_id`\) REFERENCES `users` \(`id`\) ON DELETE RESTRICT/', $adjustments);
        $this->assertStringNotContainsString('updated_at', $adjustments);
    }

    public function test_a_product_with_adjustments_cannot_be_hard_deleted(): void
    {
        $product = Product::factory()->create();
        $user = User::factory()->create();
        $this->adjustmentRow($product, $user);

        $this->expectException(QueryException::class);

        try {
            DB::table('products')->where('id', $product->id)->delete();
        } finally {
            $this->assertSame(1, StockAdjustment::count());
        }
    }
}
