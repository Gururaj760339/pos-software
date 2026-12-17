<?php

namespace App\Services\Barcode;

/**
 * Adapter Pattern (POS_DEVELOPMENT_PLAN.md §5): insulates the app from the
 * specific third-party barcode library's API, so it could be swapped later
 * without touching ProductService or any controller.
 */
interface BarcodeGeneratorInterface
{
    /**
     * A new, Code128-compatible value. The caller is responsible for
     * checking uniqueness against products.barcode and retrying on collision.
     */
    public function generateValue(): string;

    /**
     * Renders the given value as a Code128 PNG image, base64-encoded,
     * for embedding in a label (Blade view consumed by dompdf).
     */
    public function renderPngBase64(string $value): string;
}
