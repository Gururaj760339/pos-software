<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Database-level guarantee that an account has at most one
     * `AccountOpeningBalance` account_transactions row (Phase 3 Financial
     * Integrity Audit §5), mirroring stock_movements.opening_stock_guard.
     *
     * `opening_balance_guard` is a STORED GENERATED column equal to
     * `account_id` for opening-balance rows and NULL for every other row.
     * MySQL treats NULLs in a unique index as distinct, so transfer and
     * other ordinary rows stay unlimited per account, while a second
     * opening-balance row for the same account is rejected by the engine.
     *
     * Purely additive: one derived column and one index; no existing row
     * is rewritten, deleted, or reinterpreted.
     */
    public function up(): void
    {
        Schema::table('account_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('opening_balance_guard')
                ->nullable()
                ->storedAs("CASE WHEN reference_type = 'AccountOpeningBalance' THEN account_id ELSE NULL END")
                ->after('reference_id');
        });

        Schema::table('account_transactions', function (Blueprint $table) {
            $table->unique('opening_balance_guard', 'account_transactions_opening_balance_guard_unique');
        });
    }

    public function down(): void
    {
        Schema::table('account_transactions', function (Blueprint $table) {
            $table->dropUnique('account_transactions_opening_balance_guard_unique');
            $table->dropColumn('opening_balance_guard');
        });
    }
};
