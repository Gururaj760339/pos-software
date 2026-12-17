<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Database-level guarantee that one stock adjustment produces at most one
     * stock_movements row (§3.3: "one adjustment produces exactly one stock
     * movement"), the same pattern as opening_stock_guard.
     *
     * `stock_adjustment_guard` is a STORED GENERATED column equal to
     * `reference_id` for `StockAdjustment` rows and NULL for every other row.
     * MySQL treats NULLs in a unique index as distinct, so sales, purchases,
     * opening stock and voids are unaffected, while a second movement for the
     * same adjustment is rejected by the engine itself.
     *
     * Purely additive: no existing row is rewritten, deleted, or reinterpreted.
     */
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('stock_adjustment_guard')
                ->nullable()
                ->storedAs("CASE WHEN reference_type = 'StockAdjustment' THEN reference_id ELSE NULL END")
                ->after('reference_id');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unique('stock_adjustment_guard', 'stock_movements_stock_adjustment_guard_unique');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropUnique('stock_movements_stock_adjustment_guard_unique');
            $table->dropColumn('stock_adjustment_guard');
        });
    }
};
