<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Thin, non-authoritative metadata (§0.1, §3.2.14): who adjusted, why,
     * and in which direction. It deliberately has no quantity_before /
     * quantity_after — those live only on the paired stock_movements row,
     * so the two can never disagree. Append-only: no updated_at.
     */
    public function up(): void
    {
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->enum('type', ['increase', 'decrease']);
            $table->decimal('quantity', 12, 3);
            $table->string('reason');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['product_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
