<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ProductService;
use App\Services\StockAdjustmentService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 4 HTTP behaviour: stock views (§2.2), the adjustment form (§2.7),
 * and server-side authorization for every route.
 */
class StockManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function product(array $attributes = [], string $initialStock = '0'): Product
    {
        return app(ProductService::class)->create(array_merge([
            'name' => 'Product-'.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'unit' => 'pcs',
            'cost_price' => '1.00',
            'selling_price' => '2.00',
            'initial_stock' => $initialStock,
        ], $attributes));
    }

    private function validPayload(Product $product, array $overrides = []): array
    {
        return array_merge([
            'product_id' => $product->id,
            'type' => 'decrease',
            'quantity' => '2',
            'reason' => 'Damaged in storage',
        ], $overrides);
    }

    // --- Authorization ---

    public static function protectedGetRoutes(): array
    {
        return [['/stock'], ['/stock/adjust']];
    }

    #[DataProvider('protectedGetRoutes')]
    public function test_guests_are_redirected_to_login(string $uri): void
    {
        $this->get($uri)->assertRedirect('/login');
    }

    public function test_guests_cannot_post_an_adjustment(): void
    {
        $this->post('/stock/adjust', [])->assertRedirect('/login');
        $this->assertSame(0, StockAdjustment::count());
    }

    public function test_cashier_cannot_view_stock_history_or_adjust(): void
    {
        $this->actingAs($this->userWithRole('admin'));
        $product = $this->product([], '5');

        $cashier = $this->userWithRole('cashier');
        $this->actingAs($cashier)->get('/stock')->assertForbidden();
        $this->actingAs($cashier)->get("/stock/{$product->id}/history")->assertForbidden();
        $this->actingAs($cashier)->get('/stock/adjust')->assertForbidden();
        $this->actingAs($cashier)->post('/stock/adjust', $this->validPayload($product))->assertForbidden();

        $this->assertSame(0, StockAdjustment::count());
        $this->assertSame('5.000', (string) $product->fresh()->current_stock);
    }

    public static function privilegedRoles(): array
    {
        return [['admin'], ['manager']];
    }

    #[DataProvider('privilegedRoles')]
    public function test_admin_and_manager_can_view_and_adjust_stock(string $role): void
    {
        $user = $this->userWithRole($role);
        $this->actingAs($user);
        $product = $this->product([], '5');

        $this->get('/stock')->assertOk()->assertSee($product->name);
        $this->get("/stock/{$product->id}/history")->assertOk();
        $this->get('/stock/adjust')->assertOk();

        $this->post('/stock/adjust', $this->validPayload($product))
            ->assertRedirect("/stock/{$product->id}/history");

        $this->assertSame('3.000', (string) $product->fresh()->current_stock);
    }

    public function test_the_stock_nav_link_is_shown_only_to_roles_that_can_view_stock(): void
    {
        $this->actingAs($this->userWithRole('manager'))->get('/dashboard')->assertSee(route('stock.index'));
        $this->actingAs($this->userWithRole('cashier'))->get('/dashboard')->assertDontSee(route('stock.index'));
    }

    // --- Adjustment over HTTP ---

    public function test_a_successful_adjustment_reports_before_and_after_from_the_movement(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $product = $this->product([], '10');

        $this->post('/stock/adjust', $this->validPayload($product, ['quantity' => '2.5']))
            ->assertRedirect("/stock/{$product->id}/history")
            ->assertSessionHas('status', 'Stock adjusted: 10.000 → 7.500.');

        $adjustment = StockAdjustment::sole();
        $this->assertSame('7.500', (string) $adjustment->stockMovement->quantity_after);
    }

    public function test_the_reason_is_required_over_http(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $product = $this->product([], '5');

        $this->post('/stock/adjust', $this->validPayload($product, ['reason' => '']))
            ->assertSessionHasErrors('reason');

        $this->assertSame(0, StockAdjustment::count());
    }

    public static function invalidHttpQuantities(): array
    {
        return [['0'], ['-1'], ['1.0005'], ['abc'], ['1e2'], ['']];
    }

    #[DataProvider('invalidHttpQuantities')]
    public function test_invalid_quantities_are_rejected_over_http(string $quantity): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $product = $this->product([], '5');

        $this->post('/stock/adjust', $this->validPayload($product, ['quantity' => $quantity]))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(0, StockAdjustment::count());
        $this->assertSame('5.000', (string) $product->fresh()->current_stock);
    }

    public function test_an_invalid_type_is_rejected_over_http(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $product = $this->product([], '5');

        $this->post('/stock/adjust', $this->validPayload($product, ['type' => 'set']))
            ->assertSessionHasErrors('type');
    }

    public function test_the_negative_stock_guard_is_reported_as_a_form_error(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $product = $this->product([], '1');

        $this->from('/stock/adjust')
            ->post('/stock/adjust', $this->validPayload($product, ['quantity' => '5']))
            ->assertRedirect('/stock/adjust')
            ->assertSessionHasErrors('quantity');

        $this->assertSame('1.000', (string) $product->fresh()->current_stock);
    }

    public function test_a_deactivated_product_cannot_be_adjusted_over_http(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $product = $this->product([], '5');
        app(ProductService::class)->deactivate($product);

        $this->post('/stock/adjust', $this->validPayload($product))
            ->assertSessionHasErrors('product_id');

        $this->assertSame(0, StockAdjustment::count());
    }

    public function test_the_adjust_form_lists_only_active_products_and_preselects_one(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $active = $this->product(['name' => 'Active Widget']);
        $inactive = $this->product(['name' => 'Retired Widget']);
        app(ProductService::class)->deactivate($inactive);

        $html = $this->get("/stock/adjust?product_id={$active->id}")
            ->assertOk()
            ->assertSee('Active Widget')
            ->assertDontSee('Retired Widget')
            ->getContent();

        $this->assertMatchesRegularExpression('/<option value="'.$active->id.'"[^>]*\bselected\b/', $html);
    }

    // --- Stock list filters ---

    public function test_search_matches_name_sku_and_barcode(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $this->product(['name' => 'Blue Mug', 'sku' => 'MUG-BLUE', 'barcode' => '111111111111']);
        $this->product(['name' => 'Red Plate', 'sku' => 'PLT-RED', 'barcode' => '222222222222']);

        $this->get('/stock?search=Blue')->assertSee('Blue Mug')->assertDontSee('Red Plate');
        $this->get('/stock?search=PLT-RED')->assertSee('Red Plate')->assertDontSee('Blue Mug');
        $this->get('/stock?search=222222')->assertSee('Red Plate')->assertDontSee('Blue Mug');
    }

    public function test_search_treats_like_wildcards_literally(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $this->product(['name' => 'Plain Product']);

        $this->get('/stock?search=%25')->assertDontSee('Plain Product');
        $this->get('/stock?search=_')->assertDontSee('Plain Product');
    }

    public function test_category_filter(): void
    {
        $this->actingAs($this->userWithRole('admin'));
        $drinks = Category::create(['name' => 'Drinks', 'slug' => 'drinks']);
        $snacks = Category::create(['name' => 'Snacks', 'slug' => 'snacks']);
        $this->product(['name' => 'Cola', 'category_id' => $drinks->id]);
        $this->product(['name' => 'Crisps', 'category_id' => $snacks->id]);

        $this->get("/stock?category_id={$drinks->id}")->assertSee('Cola')->assertDontSee('Crisps');
    }

    public function test_low_and_out_of_stock_filters(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $this->product(['name' => 'Empty Item', 'reorder_level' => '5'], '0');
        $this->product(['name' => 'Scarce Item', 'reorder_level' => '5'], '5');
        $this->product(['name' => 'Plenty Item', 'reorder_level' => '5'], '50');
        $this->product(['name' => 'Untracked Item', 'reorder_level' => '0'], '3');

        $this->get('/stock?status=out')
            ->assertSee('Empty Item')->assertDontSee('Scarce Item')->assertDontSee('Plenty Item')->assertDontSee('Untracked Item');

        $this->get('/stock?status=low')
            ->assertSee('Scarce Item')->assertDontSee('Empty Item')->assertDontSee('Plenty Item')->assertDontSee('Untracked Item');

        $this->get('/stock?status=all')
            ->assertSee('Empty Item')->assertSee('Scarce Item')->assertSee('Plenty Item')->assertSee('Untracked Item');
    }

    public function test_an_unknown_status_filter_falls_back_to_all(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $this->product(['name' => 'Any Item'], '10');

        $this->get('/stock?status=bogus')->assertOk()->assertSee('Any Item');
    }

    public function test_stock_status_matches_the_filter_boundaries(): void
    {
        $make = fn (string $stock, string $reorder) => tap(new Product(), function (Product $p) use ($stock, $reorder) {
            $p->current_stock = $stock;
            $p->reorder_level = $reorder;
        });

        $this->assertSame('out', $make('0', '5')->stockStatus());
        $this->assertSame('out', $make('-1', '5')->stockStatus());
        $this->assertSame('low', $make('5', '5')->stockStatus());
        $this->assertSame('low', $make('0.001', '5')->stockStatus());
        $this->assertSame('ok', $make('5.001', '5')->stockStatus());
        $this->assertSame('ok', $make('3', '0')->stockStatus());
    }

    // --- History ---

    public function test_history_lists_every_movement_newest_first_with_before_and_after(): void
    {
        $user = $this->userWithRole('manager');
        $this->actingAs($user);
        $product = $this->product([], '10');

        $service = app(StockAdjustmentService::class);
        $service->adjust(['product_id' => $product->id, 'type' => 'decrease', 'quantity' => '3', 'reason' => 'First reason']);
        $service->adjust(['product_id' => $product->id, 'type' => 'increase', 'quantity' => '1', 'reason' => 'Second reason']);

        $this->get("/stock/{$product->id}/history")
            ->assertOk()
            ->assertSeeInOrder(['Second reason', 'First reason'])
            ->assertSeeInOrder(['7.000', '+1.000', '8.000'])
            ->assertSeeInOrder(['10.000', '-3.000', '7.000'])
            ->assertSee('Opening stock')
            ->assertSee($user->name);
    }

    public function test_history_stays_viewable_after_the_product_is_deactivated(): void
    {
        $this->actingAs($this->userWithRole('manager'));
        $product = $this->product(['name' => 'Discontinued Thing'], '4');
        app(ProductService::class)->deactivate($product);

        $this->get("/stock/{$product->id}/history")
            ->assertOk()
            ->assertSee('Discontinued Thing')
            ->assertSee('Deactivated');

        $this->assertSame(1, StockMovement::where('product_id', $product->id)->count());
    }
}
