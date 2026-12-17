<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Barcode\BarcodeGeneratorInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Business logic for the product catalog, including the opening-stock
 * ledger workflow (POS_DEVELOPMENT_PLAN.md §6.2). This is the ONLY code path
 * that is ever allowed to write an `opening_stock` stock_movements row —
 * update() never does, which is what prevents a duplicate opening stock entry.
 */
class ProductService
{
    /**
     * How many times to regenerate and retry an auto-generated barcode after
     * a genuine unique-constraint collision, before giving up.
     */
    private const MAX_BARCODE_GENERATION_RETRIES = 5;

    public function __construct(private readonly BarcodeGeneratorInterface $barcodeGenerator)
    {
    }

    /**
     * The uploaded image (if any) is stored BEFORE the database write, and
     * cleaned up again if the database write ultimately fails — so a failed
     * create() never leaves an orphaned file on disk.
     */
    public function create(array $data, ?UploadedFile $image = null): Product
    {
        $imagePath = null;

        if ($image) {
            $imagePath = $this->storeImage($image);

            if ($imagePath === false) {
                throw new RuntimeException('Failed to store the product image.');
            }
        }

        try {
            return $this->createWithBarcodeRetry($data, $imagePath);
        } catch (Throwable $e) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $e;
        }
    }

    /**
     * Inserts the product row, retrying with a freshly generated barcode if
     * (and only if) the failure was a genuine barcode unique-constraint
     * collision on an auto-generated value. A manually supplied barcode that
     * loses the same race is reported back as a clean validation error
     * instead of bubbling up as an uncaught 500.
     */
    private function createWithBarcodeRetry(array $data, ?string $imagePath): Product
    {
        $manualBarcode = $data['barcode'] ?? null;
        $manualBarcode = $manualBarcode !== '' ? $manualBarcode : null;
        $attempt = 0;

        while (true) {
            $attempt++;
            $barcode = $manualBarcode ?? $this->barcodeGenerator->generateValue();

            try {
                return DB::transaction(function () use ($data, $imagePath, $barcode) {
                    $product = Product::create([
                        'category_id' => $data['category_id'] ?? null,
                        'name' => $data['name'],
                        'sku' => $data['sku'],
                        'barcode' => $barcode,
                        'unit' => $data['unit'],
                        'cost_price' => $data['cost_price'],
                        'selling_price' => $data['selling_price'],
                        'tax_rate' => $data['tax_rate'] ?? 0,
                        'description' => $data['description'] ?? null,
                        'reorder_level' => $data['reorder_level'] ?? 0,
                        'is_active' => true,
                    ]);

                    if ($imagePath !== null) {
                        $product->image_path = $imagePath;
                    }

                    $initialStock = (float) ($data['initial_stock'] ?? 0);

                    if ($initialStock > 0) {
                        $this->recordOpeningStock($product, $initialStock);
                    }

                    $product->save();

                    activity()->causedBy(auth()->user())->performedOn($product)->log('product_created');

                    return $product->fresh();
                });
            } catch (UniqueConstraintViolationException $e) {
                if (! $this->isBarcodeUniqueViolation($e)) {
                    throw $e;
                }

                if ($manualBarcode !== null) {
                    throw ValidationException::withMessages([
                        'barcode' => ['This barcode has just been taken by another product. Please choose a different one.'],
                    ]);
                }

                if ($attempt >= self::MAX_BARCODE_GENERATION_RETRIES) {
                    throw new RuntimeException('Unable to generate a unique barcode after multiple attempts.');
                }

                // Genuine collision on an auto-generated value: try again with a new one.
                continue;
            }
        }
    }

    private function isBarcodeUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        return str_contains((string) $e->index, 'barcode');
    }

    /**
     * Never touches stock_movements or current_stock — opening stock is a
     * create-only concept (§0.1). `initial_stock` is not even accepted here.
     *
     * Image replacement order is deliberate: the new file is stored and
     * verified BEFORE the database is touched, the database is updated
     * inside its own transaction, and the OLD file is deleted only after
     * that transaction has committed successfully. If storing the new file
     * fails, the old file and the existing database path are left
     * completely untouched. If the database write fails, the newly stored
     * file is removed so it is never left orphaned on disk.
     */
    public function update(Product $product, array $data, ?UploadedFile $image = null): Product
    {
        if (array_key_exists('unit', $data) && $data['unit'] !== $product->unit && $product->hasStockHistory()) {
            throw new RuntimeException('Cannot change unit after stock history exists.');
        }

        $oldImagePath = $product->image_path;
        $newImagePath = null;

        if ($image) {
            $newImagePath = $this->storeImage($image);

            if ($newImagePath === false) {
                throw new RuntimeException('Failed to store the replacement product image.');
            }
        }

        try {
            $updated = DB::transaction(function () use ($product, $data, $newImagePath) {
                $product->fill([
                    'category_id' => $data['category_id'] ?? null,
                    'name' => $data['name'],
                    'sku' => $data['sku'],
                    'barcode' => $data['barcode'],
                    'cost_price' => $data['cost_price'],
                    'selling_price' => $data['selling_price'],
                    'tax_rate' => $data['tax_rate'] ?? 0,
                    'description' => $data['description'] ?? null,
                    'reorder_level' => $data['reorder_level'] ?? 0,
                ]);

                if (array_key_exists('unit', $data)) {
                    $product->unit = $data['unit'];
                }

                if ($newImagePath !== null) {
                    $product->image_path = $newImagePath;
                }

                $product->save();

                activity()->causedBy(auth()->user())->performedOn($product)->log('product_updated');

                return $product->fresh();
            });
        } catch (Throwable $e) {
            if ($newImagePath !== null) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $e;
        }

        if ($newImagePath !== null && $oldImagePath && $oldImagePath !== $newImagePath) {
            $this->deleteImageIfUnreferenced($oldImagePath, $product->id);
        }

        return $updated;
    }

    /**
     * Deactivate + soft delete. Never a hard delete — stock_movements rows
     * referencing this product must always remain resolvable (§3.1).
     */
    public function deactivate(Product $product): void
    {
        $product->is_active = false;
        $product->save();
        $product->delete();

        activity()->causedBy(auth()->user())->performedOn($product)->log('product_deactivated');
    }

    public function reactivate(Product $product): void
    {
        $product->restore();
        $product->is_active = true;
        $product->save();

        activity()->causedBy(auth()->user())->performedOn($product)->log('product_reactivated');
    }

    private function recordOpeningStock(Product $product, float $quantity): void
    {
        StockMovement::create([
            'product_id' => $product->id,
            'type' => 'opening_stock',
            'quantity_before' => 0,
            'quantity_change' => $quantity,
            'quantity_after' => $quantity,
            'reference_type' => 'ProductOpeningStock',
            'reference_id' => $product->id,
            'user_id' => auth()->id(),
        ]);

        $product->current_stock = $quantity;
    }

    private function storeImage(UploadedFile $image): string|false
    {
        return $image->store('products', 'public');
    }

    /**
     * Deletes a stored image only if no other product (including soft-deleted
     * ones) still references the same path, so a shared/reused path is never
     * removed out from under another product.
     */
    private function deleteImageIfUnreferenced(string $path, int $excludingProductId): void
    {
        $stillReferenced = Product::withTrashed()
            ->where('image_path', $path)
            ->where('id', '!=', $excludingProductId)
            ->exists();

        if (! $stillReferenced) {
            Storage::disk('public')->delete($path);
        }
    }
}
