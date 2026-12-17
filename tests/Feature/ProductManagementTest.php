<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ProductService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function manager(): User
    {
        $user = User::factory()->create();
        $user->assignRole('manager');

        return $user;
    }

    private function cashier(): User
    {
        $user = User::factory()->create();
        $user->assignRole('cashier');

        return $user;
    }

    private function baseProductData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Product',
            'sku' => 'SKU-0001',
            'unit' => 'pcs',
            'cost_price' => 10,
            'selling_price' => 15,
        ], $overrides);
    }

    // --- Authorization ---

    public function test_guest_is_redirected_from_products(): void
    {
        $this->get('/products')->assertRedirect('/login');
    }

    public function test_cashier_cannot_view_products(): void
    {
        $this->actingAs($this->cashier())->get('/products')->assertForbidden();
    }

    public function test_manager_can_view_and_create_products(): void
    {
        $manager = $this->manager();

        $this->actingAs($manager)->get('/products')->assertOk();
        $this->actingAs($manager)->post('/products', $this->baseProductData())->assertRedirect('/products');
        $this->assertDatabaseHas('products', ['sku' => 'SKU-0001']);
    }

    // --- Basic CRUD ---

    public function test_admin_can_create_a_product_with_an_auto_generated_barcode(): void
    {
        $this->actingAs($this->admin())->post('/products', $this->baseProductData())
            ->assertRedirect('/products');

        $product = Product::where('sku', 'SKU-0001')->firstOrFail();
        $this->assertNotEmpty($product->barcode);
    }

    public function test_admin_can_update_a_product(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/products', $this->baseProductData());
        $product = Product::where('sku', 'SKU-0001')->firstOrFail();

        $this->actingAs($admin)->put("/products/{$product->id}", $this->baseProductData([
            'name' => 'Updated Name',
            'barcode' => $product->barcode,
        ]))->assertRedirect('/products');

        $this->assertSame('Updated Name', $product->fresh()->name);
    }

    public function test_admin_can_deactivate_and_reactivate_a_product(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/products', $this->baseProductData());
        $product = Product::where('sku', 'SKU-0001')->firstOrFail();

        $this->actingAs($admin)->delete("/products/{$product->id}")->assertRedirect('/products');
        $product->refresh();
        $this->assertTrue($product->trashed());
        $this->assertFalse($product->is_active);

        $this->actingAs($admin)->post("/products/{$product->id}/reactivate")->assertRedirect('/products');
        $product->refresh();
        $this->assertFalse($product->trashed());
        $this->assertTrue($product->is_active);
    }

    public function test_a_product_is_never_hard_deleted(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/products', $this->baseProductData());
        $product = Product::where('sku', 'SKU-0001')->firstOrFail();

        $this->actingAs($admin)->delete("/products/{$product->id}");

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertNotNull($product->fresh()->deleted_at);
    }

    // --- Barcode uniqueness ---

    public function test_duplicate_barcode_is_rejected_on_create(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/products', $this->baseProductData(['barcode' => '123456789012']));

        $this->actingAs($admin)->post('/products', $this->baseProductData([
            'sku' => 'SKU-0002',
            'barcode' => '123456789012',
        ]))->assertSessionHasErrors('barcode');

        $this->assertSame(1, Product::where('barcode', '123456789012')->count());
    }

    public function test_duplicate_sku_is_rejected_on_create(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/products', $this->baseProductData());

        $this->actingAs($admin)->post('/products', $this->baseProductData())
            ->assertSessionHasErrors('sku');
    }

    // --- Image upload ---

    public function test_a_valid_image_is_stored_on_the_public_disk(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $image = UploadedFile::fake()->image('product.jpg', 100, 100)->size(500);

        $this->actingAs($admin)->post('/products', array_merge($this->baseProductData(), [
            'image' => $image,
        ]))->assertRedirect('/products');

        $product = Product::where('sku', 'SKU-0001')->firstOrFail();
        $this->assertNotNull($product->image_path);
        Storage::disk('public')->assertExists($product->image_path);
    }

    public function test_an_invalid_image_file_is_rejected(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $notAnImage = UploadedFile::fake()->create('product.pdf', 100, 'application/pdf');

        $this->actingAs($admin)->post('/products', array_merge($this->baseProductData(), [
            'image' => $notAnImage,
        ]))->assertSessionHasErrors('image');

        $this->assertDatabaseMissing('products', ['sku' => 'SKU-0001']);
    }

    public function test_an_oversized_image_is_rejected(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $tooLarge = UploadedFile::fake()->image('product.jpg')->size(3000);

        $this->actingAs($admin)->post('/products', array_merge($this->baseProductData(), [
            'image' => $tooLarge,
        ]))->assertSessionHasErrors('image');
    }

    // --- Opening stock / ledger integrity ---

    public function test_opening_stock_creates_exactly_one_ledger_entry_and_matches_cached_stock(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/products', $this->baseProductData([
            'initial_stock' => 25,
        ]))->assertRedirect('/products');

        $product = Product::where('sku', 'SKU-0001')->firstOrFail();

        $this->assertSame(1, StockMovement::where('product_id', $product->id)->count());

        $movement = StockMovement::where('product_id', $product->id)->first();
        $this->assertSame('opening_stock', $movement->type);
        $this->assertSame('25.000', (string) $movement->quantity_after);

        $this->assertSame('25.000', (string) $product->fresh()->current_stock);
    }

    public function test_no_opening_stock_entry_is_created_when_initial_stock_is_zero_or_absent(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/products', $this->baseProductData());

        $product = Product::where('sku', 'SKU-0001')->firstOrFail();
        $this->assertSame(0, StockMovement::where('product_id', $product->id)->count());
    }

    public function test_updating_a_product_never_creates_an_additional_opening_stock_entry(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/products', $this->baseProductData([
            'initial_stock' => 10,
        ]));
        $response->assertSessionHasNoErrors();
        $product = Product::where('sku', 'SKU-0001')->firstOrFail();

        $this->actingAs($admin)->put("/products/{$product->id}", $this->baseProductData([
            'name' => 'Renamed',
            'barcode' => $product->barcode,
        ]));

        $this->assertSame(1, StockMovement::where('product_id', $product->id)->count());
        $this->assertSame('10.000', (string) $product->fresh()->current_stock);
    }

    // --- Unit immutability ---

    public function test_unit_cannot_be_changed_once_stock_history_exists(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/products', $this->baseProductData([
            'initial_stock' => 5,
        ]));
        $product = Product::where('sku', 'SKU-0001')->firstOrFail();
        $this->assertTrue($product->hasStockHistory());

        $this->actingAs($admin)->put("/products/{$product->id}", $this->baseProductData([
            'barcode' => $product->barcode,
            'unit' => 'kg',
        ]))->assertSessionHasErrors('unit');

        $this->assertSame('pcs', $product->fresh()->unit);
    }

    public function test_unit_can_be_changed_when_no_stock_history_exists(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/products', $this->baseProductData());
        $product = Product::where('sku', 'SKU-0001')->firstOrFail();
        $this->assertFalse($product->hasStockHistory());

        $this->actingAs($admin)->put("/products/{$product->id}", $this->baseProductData([
            'barcode' => $product->barcode,
            'unit' => 'kg',
        ]))->assertRedirect('/products');

        $this->assertSame('kg', $product->fresh()->unit);
    }

    public function test_service_layer_also_rejects_a_unit_change_after_stock_history_as_defense_in_depth(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        /** @var ProductService $service */
        $service = $this->app->make(ProductService::class);
        $product = $service->create($this->baseProductData(['initial_stock' => 1]));

        $this->expectException(RuntimeException::class);
        $service->update($product, $this->baseProductData(['unit' => 'kg', 'barcode' => $product->barcode]));
    }

    // --- Transaction atomicity ---

    public function test_a_failed_update_leaves_stock_and_ledger_completely_unchanged(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        /** @var ProductService $service */
        $service = $this->app->make(ProductService::class);
        $product = $service->create($this->baseProductData(['initial_stock' => 7]));

        $stockBefore = $product->fresh()->current_stock;
        $movementCountBefore = StockMovement::where('product_id', $product->id)->count();

        try {
            $service->update($product, $this->baseProductData(['unit' => 'kg', 'barcode' => $product->barcode]));
        } catch (RuntimeException $e) {
            // expected
        }

        $this->assertSame((string) $stockBefore, (string) $product->fresh()->current_stock);
        $this->assertSame($movementCountBefore, StockMovement::where('product_id', $product->id)->count());
        $this->assertSame('pcs', $product->fresh()->unit);
    }
}
