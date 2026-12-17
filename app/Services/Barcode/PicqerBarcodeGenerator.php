<?php

namespace App\Services\Barcode;

use Picqer\Barcode\BarcodeGeneratorPNG;

class PicqerBarcodeGenerator implements BarcodeGeneratorInterface
{
    public function generateValue(): string
    {
        // 12 random digits — printable, Code128-compatible, and distinct in
        // appearance from a real EAN/UPC so it's never mistaken for one.
        return (string) random_int(100000000000, 999999999999);
    }

    public function renderPngBase64(string $value): string
    {
        $generator = new BarcodeGeneratorPNG();
        $png = $generator->getBarcode($value, BarcodeGeneratorPNG::TYPE_CODE_128);

        return base64_encode($png);
    }
}
