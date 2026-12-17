<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('business_name');
            $table->string('currency_code', 10)->default('USD');
            $table->string('currency_symbol', 10)->default('$');
            $table->decimal('default_tax_rate', 5, 2)->default(0);
            $table->boolean('allow_negative_stock')->default(false);
            $table->boolean('allow_negative_account_balance')->default(false);
            $table->string('invoice_prefix', 20)->default('INV-');
            $table->string('purchase_invoice_prefix', 20)->default('PUR-');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
