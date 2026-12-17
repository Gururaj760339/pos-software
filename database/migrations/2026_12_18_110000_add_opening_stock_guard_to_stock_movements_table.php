<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds a database-level guarantee that a product can have at most one
     * `opening_stock` stock_movements row (Phase 2 Final Integrity Audit §6).
     *
     * `opening_stock_guard` is a STORED GENERATED column that evaluates to
     * `product_id` when `type = 'opening_stock'`, and to NULL for every
     * other movement type. A UNIQUE index on that column then enforces the
     * rule at the engine level: MySQL treats every NULL in a unique index as
     * distinct, so ordinary movement types (which always generate NULL) can
     * still have unlimited rows per product, while a second opening_stock
     * row for the same product_id collides with the first and is rejected
     * by the database itself — not merely by application logic.
     *
     * This is purely additive: it adds one derived column and one index,
     * computed from existing columns, and does not rewrite, delete, or
     * reinterpret any existing stock_movements row.
     */
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('opening_stock_guard')
                ->nullable()
                ->storedAs("CASE WHEN type = 'opening_stock' THEN product_id ELSE NULL END")
                ->after('type');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unique('opening_stock_guard', 'stock_movements_opening_stock_guard_unique');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropUnique('stock_movements_opening_stock_guard_unique');
            $table->dropColumn('opening_stock_guard');
        });
    }
};
