<?php

namespace App\Providers;

use App\Services\Barcode\BarcodeGeneratorInterface;
use App\Services\Barcode\PicqerBarcodeGenerator;
use Illuminate\Support\ServiceProvider;

/**
 * Binds domain Service/Repository interfaces to their implementations.
 * Populated as each module's interfaces are introduced.
 */
class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BarcodeGeneratorInterface::class, PicqerBarcodeGenerator::class);
    }
}
