<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The authoritative, append-only cash-flow ledger (§3.2.7). Never
     * updated or deleted after insert — no updated_at column, by design,
     * matching the stock_movements append-only pattern from Phase 2.
     *
     * `account_transfer_id` + `transfer_leg` are populated only on the two
     * rows belonging to an actual Account Transfer (§0.1, §6.3); the unique
     * constraint on `(account_transfer_id, transfer_leg)` relies on MySQL
     * treating a NULL in either column as not participating in the index,
     * so every non-transfer row is silently exempt from it while the two
     * transfer rows are guaranteed, at the schema level, to never collide
     * (never two `source` rows or two `destination` rows for the same
     * transfer).
     */
    public function up(): void
    {
        Schema::create('account_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->enum('type', ['in', 'out']);
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->string('description')->nullable();
            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('account_transfer_id')->nullable()->constrained('account_transfers')->restrictOnDelete();
            $table->enum('transfer_leg', ['source', 'destination'])->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('transaction_date');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['account_id', 'transaction_date']);
            $table->index(['reference_type', 'reference_id']);
            $table->unique(['account_transfer_id', 'transfer_leg'], 'account_transactions_transfer_leg_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_transactions');
    }
};
