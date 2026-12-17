<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ProductService;
use App\Services\StockAdjustmentService;
use App\Support\Quantity;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POS_DEVELOPMENT_PLAN.md §6.6 / §9: an adjustment and its paired stock
 * movement are written together and always agree, current_stock always
 * equals the ledger sum, the negative-stock guard follows
 * settings.allow_negative_stock, and any failure rolls everything back.
 */
class StockAdjustmentServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(SettingsSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('manager');
        $this->actingAs($user);
    }

    private function productWithStock(string $initialStock = '0'): Product
    {
        return app(ProductService::class)->create([
            'name' => 'Product-'.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'unit' => 'pcs',
            'cost_price' => '1.00',
            'selling_price' => '2.00',
            'initial_stock' => $initialStock,
        ]);
    }

    private function adjust(Product $product, string $type, mixed $quantity, string $reason = 'Stock count correction'): StockAdjustment
    {
        return app(StockAdjustmentService::class)->adjust([
            'product_id' => $product->id,
            'type' => $type,
            'quantity' => $quantity,
            'reason' => $reason,
        ]);
    }

    private function ledgerSum(Product $product): string
    {
        $sum = StockMovement::where('product_id', $product->id)->sum('quantity_change');

        return bcadd((string) $sum, '0', 3);
    }

    private function assertRejected(callable $action, string $field): void
    {
        try {
            $action();
            $this->fail("Expected a ValidationException on '{$field}'.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    // --- The paired write (§6.6, §9 it_keeps_adjustment_and_movement_in_sync) ---

    public function test_it_keeps_adjustment_and_movement_in_sync(): void
    {
        $product = $this->productWithStock('10');

        $adjustment = $this->adjust($product, 'decrease', '3', 'Damaged in storage');

        $movement = $adjustment->stockMovement;
        $this->assertNotNull($movement);
        $this->assertSame('adjustment_decrease', $movement->type);
        $this->assertSame('10.000', (string) $movement->quantity_before);
        $this->assertSame('-3.000', (string) $movement->quantity_change);
        $this->assertSame('7.000', (string) $movement->quantity_after);
        $this->assertSame('StockAdjustment', $movement->reference_type);
        $this->assertSame($adjustment->id, $movement->reference_id);
        $this->assertSame('Damaged in storage', $movement->reason);
        $this->assertSame($adjustment->user_id, $movement->user_id);

        $this->assertSame('decrease', $adjustment->type);
        $this->assertSame('3.000', (string) $adjustment->fresh()->quantity);
        $this->assertSame('7.000', (string) $product->fresh()->current_stock);
    }

    public function test_an_increase_creates_a_positive_movement(): void
    {
        $product = $this->productWithStock('2');

        $movement = $this->adjust($product, 'increase', '5.5')->stockMovement;

        $this->assertSame('adjustment_increase', $movement->type);
        $this->assertSame('2.000', (string) $movement->quantity_before);
        $this->assertSame('5.500', (string) $movement->quantity_change);
        $this->assertSame('7.500', (string) $movement->quantity_after);
        $this->assertSame('7.500', (string) $product->fresh()->current_stock);
    }

    public function test_each_adjustment_creates_exactly_one_movement(): void
    {
        $product = $this->productWithStock('0');

        $a = $this->adjust($product, 'increase', '4');
        $b = $this->adjust($product, 'decrease', '1');

        foreach ([$a, $b] as $adjustment) {
            $this->assertSame(1, StockMovement::where('reference_type', 'StockAdjustment')
                ->where('reference_id', $adjustment->id)
                ->count());
        }

        $this->assertSame(2, StockAdjustment::count());
    }

    public function test_the_thin_adjustment_table_stores_no_before_or_after_quantities(): void
    {
        $columns = Schema::getColumnListing('stock_adjustments');

        $this->assertEqualsCanonicalizing(['id', 'product_id', 'user_id', 'type', 'quantity', 'reason', 'created_at'], $columns);
        $this->assertNotContains('quantity_before', $columns);
        $this->assertNotContains('quantity_after', $columns);
    }

    public function test_current_stock_always_equals_the_ledger_sum(): void
    {
        $product = $this->productWithStock('20');

        $this->adjust($product, 'decrease', '7.25');
        $this->adjust($product, 'increase', '0.125');
        $this->adjust($product, 'decrease', '12.875');
        $this->adjust($product, 'increase', '3');

        $product->refresh();
        $this->assertSame('3.000', (string) $product->current_stock);
        $this->assertSame((string) $product->current_stock, $this->ledgerSum($product));
    }

    public function test_each_movement_chains_from_the_previous_one(): void
    {
        $product = $this->productWithStock('5');

        $this->adjust($product, 'increase', '1');
        $this->adjust($product, 'decrease', '2');
        $this->adjust($product, 'increase', '0.5');

        $movements = StockMovement::where('product_id', $product->id)->orderBy('id')->get();
        $this->assertCount(4, $movements);

        for ($i = 1; $i < $movements->count(); $i++) {
            $this->assertSame((string) $movements[$i - 1]->quantity_after, (string) $movements[$i]->quantity_before);
            $this->assertSame(
                (string) $movements[$i]->quantity_after,
                bcadd((string) $movements[$i]->quantity_before, (string) $movements[$i]->quantity_change, 3)
            );
        }
    }

    public function test_quantity_math_is_exact_with_no_float_drift(): void
    {
        $product = $this->productWithStock('0');

        for ($i = 0; $i < 10; $i++) {
            $this->adjust($product, 'increase', '0.1');
        }

        // 0.1 summed ten times in binary floating point is not exactly 1.0.
        $this->assertSame('1.000', (string) $product->fresh()->current_stock);
        $this->assertSame('1.000', $this->ledgerSum($product));
    }

    // --- Validation ---

    public function test_a_reason_is_required(): void
    {
        $product = $this->productWithStock('5');

        $this->assertRejected(fn () => $this->adjust($product, 'decrease', '1', ''), 'reason');
        $this->assertRejected(fn () => $this->adjust($product, 'decrease', '1', '   '), 'reason');
        $this->assertRejected(fn () => $this->adjust($product, 'decrease', '1', str_repeat('x', 256)), 'reason');

        $this->assertSame(0, StockAdjustment::count());
        $this->assertSame('5.000', (string) $product->fresh()->current_stock);
    }

    public function test_the_type_must_be_increase_or_decrease(): void
    {
        $product = $this->productWithStock('5');

        $this->assertRejected(fn () => $this->adjust($product, 'set', '1'), 'type');
        $this->assertSame(0, StockAdjustment::count());
    }

    public static function invalidQuantities(): array
    {
        return [
            'zero' => ['0'],
            'zero with decimals' => ['0.000'],
            'negative' => ['-1'],
            'four decimals' => ['1.0005'],
            'letters' => ['abc'],
            'scientific notation' => ['1e3'],
            'empty' => [''],
            'float' => [1.5],
            'exceeds decimal(12,3)' => ['1000000000'],
        ];
    }

    #[DataProvider('invalidQuantities')]
    public function test_invalid_quantities_are_rejected_not_rounded(mixed $quantity): void
    {
        $product = $this->productWithStock('5');

        $this->assertRejected(fn () => $this->adjust($product, 'increase', $quantity), 'quantity');

        $this->assertSame(0, StockAdjustment::count());
        $this->assertSame('5.000', (string) $product->fresh()->current_stock);
    }

    public function test_three_decimal_places_are_accepted(): void
    {
        $product = $this->productWithStock('0');

        $this->adjust($product, 'increase', '2.125');

        $this->assertSame('2.125', (string) $product->fresh()->current_stock);
    }

    public function test_quantity_normalization_rules(): void
    {
        $this->assertSame('5.000', Quantity::normalize('5'));
        $this->assertSame('5.000', Quantity::normalize(5));
        $this->assertSame('2.500', Quantity::normalize('2.5'));
        $this->assertSame('999999999.999', Quantity::normalize('999999999.999'));
        $this->assertFalse(Quantity::isValid('1.0005'));
        $this->assertTrue(Quantity::fitsColumn('-999999999.999'));
        $this->assertFalse(Quantity::fitsColumn('1000000000.000'));

        $this->expectException(InvalidArgumentException::class);
        Quantity::normalize(2.5);
    }

    // --- Negative-stock guard (settings.allow_negative_stock) ---

    public function test_a_decrease_below_zero_is_blocked_by_default(): void
    {
        $product = $this->productWithStock('2');

        $this->assertRejected(fn () => $this->adjust($product, 'decrease', '2.001'), 'quantity');

        $this->assertSame('2.000', (string) $product->fresh()->current_stock);
        $this->assertSame(0, StockAdjustment::count());
        $this->assertSame(1, StockMovement::where('product_id', $product->id)->count());
    }

    public function test_a_decrease_to_exactly_zero_is_allowed(): void
    {
        $product = $this->productWithStock('2');

        $this->adjust($product, 'decrease', '2');

        $this->assertSame('0.000', (string) $product->fresh()->current_stock);
    }

    public function test_negative_stock_is_blocked_when_no_settings_row_exists(): void
    {
        DB::table('settings')->delete();
        $product = $this->productWithStock('1');

        $this->assertRejected(fn () => $this->adjust($product, 'decrease', '5'), 'quantity');
        $this->assertSame('1.000', (string) $product->fresh()->current_stock);
    }

    public function test_negative_stock_is_allowed_when_the_setting_is_enabled(): void
    {
        DB::table('settings')->where('id', 1)->update(['allow_negative_stock' => true]);
        $product = $this->productWithStock('1');

        $movement = $this->adjust($product, 'decrease', '3')->stockMovement;

        $this->assertSame('-2.000', (string) $movement->quantity_after);
        $this->assertSame('-2.000', (string) $product->fresh()->current_stock);
        $this->assertSame('-2.000', $this->ledgerSum($product));
    }

    public function test_an_increase_that_would_overflow_the_column_is_rejected(): void
    {
        $product = $this->productWithStock('0');
        $this->adjust($product, 'increase', '999999999.999');

        $this->assertRejected(fn () => $this->adjust($product, 'increase', '0.001'), 'quantity');
        $this->assertSame('999999999.999', (string) $product->fresh()->current_stock);
    }

    // --- Product availability ---

    public function test_a_deactivated_product_cannot_be_adjusted(): void
    {
        $product = $this->productWithStock('5');
        app(ProductService::class)->deactivate($product);

        $this->assertRejected(fn () => $this->adjust($product, 'increase', '1'), 'product_id');
        $this->assertSame(0, StockAdjustment::count());
    }

    public function test_an_inactive_but_not_deleted_product_cannot_be_adjusted(): void
    {
        $product = $this->productWithStock('5');
        $product->forceFill(['is_active' => false])->save();

        $this->assertRejected(fn () => $this->adjust($product, 'increase', '1'), 'product_id');
    }

    public function test_an_unknown_product_is_rejected(): void
    {
        $this->assertRejected(fn () => app(StockAdjustmentService::class)->adjust([
            'product_id' => 999999,
            'type' => 'increase',
            'quantity' => '1',
            'reason' => 'Test',
        ]), 'product_id');
    }

    // --- Atomicity and locking ---

    public function test_a_failure_while_writing_the_movement_rolls_back_the_whole_adjustment(): void
    {
        $product = $this->productWithStock('10');
        $other = $this->productWithStock('10');

        // The next adjustment id is predictable on this connection; occupy
        // its movement slot so the paired insert fails mid-transaction.
        $probe = $this->adjust($other, 'increase', '1');
        $nextId = $probe->id + 1;

        DB::table('stock_movements')->insert([
            'product_id' => $other->id,
            'type' => 'adjustment_increase',
            'quantity_before' => '11.000',
            'quantity_change' => '0.000',
            'quantity_after' => '11.000',
            'reference_type' => 'StockAdjustment',
            'reference_id' => $nextId,
            'reason' => 'Collision fixture',
            'user_id' => auth()->id(),
        ]);

        try {
            $this->adjust($product, 'decrease', '4');
            $this->fail('Expected the paired movement insert to fail.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertStringContainsString('stock_adjustment_guard', (string) $e->index);
        }

        $this->assertNull(StockAdjustment::find($nextId));
        $this->assertSame('10.000', (string) $product->fresh()->current_stock);
        $this->assertSame(1, StockMovement::where('product_id', $product->id)->count());
        $this->assertSame((string) $product->fresh()->current_stock, $this->ledgerSum($product));
    }

    public function test_the_product_row_is_locked_for_update(): void
    {
        $product = $this->productWithStock('5');

        DB::enableQueryLog();
        $this->adjust($product, 'increase', '1');
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertTrue(
            $queries->contains(fn (string $sql) => str_starts_with($sql, 'select * from `products`') && str_ends_with($sql, 'for update')),
            'Expected a SELECT ... FOR UPDATE on the products row.'
        );
    }

    public function test_the_adjustment_is_written_to_the_activity_log(): void
    {
        $product = $this->productWithStock('5');

        $adjustment = $this->adjust($product, 'increase', '1');

        $this->assertDatabaseHas('activity_log', [
            'description' => 'stock_adjusted',
            'subject_type' => StockAdjustment::class,
            'subject_id' => $adjustment->id,
        ]);
    }
}
