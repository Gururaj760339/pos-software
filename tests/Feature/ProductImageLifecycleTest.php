<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProductService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\FailingUploadedFile;
use Tests\TestCase;

/**
 * Phase 2 Final Integrity Fixes §1: ProductService::update() must never
 * delete the existing image before the replacement is safely stored, must
 * clean up a newly stored image if the database write then fails, and must
 * never delete an image file still referenced by another product.
 */
class ProductImageLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function baseProductData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Product',
            'sku' => 'SKU-IMG-0001',
            'barcode' => '600000000001',
            'unit' => 'pcs',
            'cost_price' => 10,
            'selling_price' => 15,
        ], $overrides);
    }

    public function test_successful_image_replacement_stores_new_file_and_removes_old_one(): void
    {
        $this->actingAs($this->admin());

        /** @var ProductService $service */
        $service = $this->app->make(ProductService::class);

        $product = $service->create($this->baseProductData(), UploadedFile::fake()->image('first.jpg'));
        $originalPath = $product->image_path;
        Storage::disk('public')->assertExists($originalPath);

        $updated = $service->update($product, $this->baseProductData(), UploadedFile::fake()->image('second.jpg'));

        Storage::disk('public')->assertExists($updated->image_path);
        Storage::disk('public')->assertMissing($originalPath);
        $this->assertNotSame($originalPath, $updated->image_path);
    }

    public function test_a_storage_failure_on_replacement_preserves_the_old_image_and_database_path(): void
    {
        $this->actingAs($this->admin());

        /** @var ProductService $service */
        $service = $this->app->make(ProductService::class);

        $product = $service->create($this->baseProductData(), UploadedFile::fake()->image('first.jpg'));
        $originalPath = $product->image_path;

        // Simulate a genuine storage failure (disk full, permissions, etc.)
        // via a fake upload whose store() deterministically returns false —
        // the documented non-exception failure mode of UploadedFile::store().
        $failingUpload = new FailingUploadedFile('broken.jpg', tmpfile());

        try {
            $service->update($product, $this->baseProductData(), $failingUpload);
            $this->fail('Expected a RuntimeException when the replacement image fails to store.');
        } catch (RuntimeException $e) {
            $this->assertSame('Failed to store the replacement product image.', $e->getMessage());
        }

        $product->refresh();
        $this->assertSame($originalPath, $product->image_path);
        Storage::disk('public')->assertExists($originalPath);
    }

    public function test_a_database_failure_on_update_cleans_up_the_newly_uploaded_image(): void
    {
        $this->actingAs($this->admin());

        /** @var ProductService $service */
        $service = $this->app->make(ProductService::class);

        $product = $service->create($this->baseProductData());
        $other = $service->create($this->baseProductData([
            'sku' => 'SKU-IMG-0002',
            'barcode' => '600000000002',
        ]));

        // Force a database failure on save() by colliding the SKU with another
        // product's SKU, which violates the unique constraint at write time.
        $newImage = UploadedFile::fake()->image('replacement.jpg');

        try {
            $service->update($product, $this->baseProductData([
                'sku' => $other->sku,
                'barcode' => $product->barcode,
            ]), $newImage);
            $this->fail('Expected a database unique constraint violation.');
        } catch (\Throwable $e) {
            // Any database-layer exception is acceptable here; what matters
            // is that the orphaned file was cleaned up.
        }

        $product->refresh();
        $this->assertNull($product->image_path);

        $files = Storage::disk('public')->allFiles('products');
        $this->assertCount(0, $files, 'The newly uploaded image should have been deleted after the failed database write.');
    }

    public function test_an_image_still_referenced_by_another_product_is_not_deleted(): void
    {
        $this->actingAs($this->admin());

        /** @var ProductService $service */
        $service = $this->app->make(ProductService::class);

        $product = $service->create($this->baseProductData());
        $sharedPath = UploadedFile::fake()->image('shared.jpg')->store('products', 'public');
        $product->image_path = $sharedPath;
        $product->save();

        $other = $service->create($this->baseProductData(['sku' => 'SKU-IMG-0003', 'barcode' => '600000000003']));
        $other->image_path = $sharedPath;
        $other->save();

        $service->update($product, $this->baseProductData(), UploadedFile::fake()->image('new-for-product.jpg'));

        Storage::disk('public')->assertExists($sharedPath);
        $this->assertSame($sharedPath, $other->fresh()->image_path);
    }

    public function test_create_cleans_up_the_uploaded_image_when_the_database_write_fails(): void
    {
        $this->actingAs($this->admin());

        /** @var ProductService $service */
        $service = $this->app->make(ProductService::class);

        $service->create($this->baseProductData());

        $image = UploadedFile::fake()->image('orphan-risk.jpg');

        try {
            // Duplicate SKU guarantees the insert fails after the image has
            // already been stored.
            $service->create($this->baseProductData(['barcode' => '600000000099']), $image);
            $this->fail('Expected a database unique constraint violation on the duplicate SKU.');
        } catch (\Throwable $e) {
            // expected
        }

        $files = Storage::disk('public')->allFiles('products');
        $this->assertCount(0, $files, 'A product image must not be left orphaned on disk when create() fails.');
    }
}
