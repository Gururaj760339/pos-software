<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Barcode\BarcodeGeneratorInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Business logic for the product catalog, including the opening-stock
 * ledger workflow (POS_DEVELOPMENT_PLAN.md §6.2). This is the ONLY code path
 * that is ever allowed to write an `opening_stock` stock_movements row —
 * update() never does, which is what prevents a duplicate opening stock entry.
 */
class ProductService
{
    public function __construct(private readonly BarcodeGeneratorInterface $barcodeGenerator)
    {
    }

    public function create(array $data, ?UploadedFile $image = null): Product
    {
        return DB::transaction(function () use ($data, $image) {
            $product = Product::create([
                'category_id' => $data['category_id'] ?? null,
                'name' => $data['name'],
                'sku' => $data['sku'],
                'barcode' => ($data['barcode'] ?? null) ?: $this->generateUniqueBarcode(),
                'unit' => $data['unit'],
                'cost_price' => $data['cost_price'],
                'selling_price' => $data['selling_price'],
                'tax_rate' => $data['tax_rate'] ?? 0,
                'description' => $data['description'] ?? null,
                'reorder_level' => $data['reorder_level'] ?? 0,
                'is_active' => true,
            ]);

            if ($image) {
                $product->image_path = $this->storeImage($image);
            }

            $initialStock = (float) ($data['initial_stock'] ?? 0);

            if ($initialStock > 0) {
                $this->recordOpeningStock($product, $initialStock);
            }

            $product->save();

            activity()->causedBy(auth()->user())->performedOn($product)->log('product_created');

            return $product->fresh();
        });
    }

    /**
     * Never touches stock_movements or current_stock — opening stock is a
     * create-only concept (§0.1). `initial_stock` is not even accepted here.
     */
    public function update(Product $product, array $data, ?UploadedFile $image = null): Product
    {
        return DB::transaction(function () use ($product, $data, $image) {
            if (array_key_exists('unit', $data) && $data['unit'] !== $product->unit && $product->hasStockHistory()) {
                throw new RuntimeException('Cannot change unit after stock history exists.');
            }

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

            if ($image) {
                $this->deleteImage($product);
                $product->image_path = $this->storeImage($image);
            }

            $product->save();

            activity()->causedBy(auth()->user())->performedOn($product)->log('product_updated');

            return $product->fresh();
        });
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

    private function generateUniqueBarcode(): string
    {
        do {
            $value = $this->barcodeGenerator->generateValue();
        } while (Product::withTrashed()->where('barcode', $value)->exists());

        return $value;
    }

    private function storeImage(UploadedFile $image): string
    {
        return $image->store('products', 'public');
    }

    private function deleteImage(Product $product): void
    {
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }
    }
}
