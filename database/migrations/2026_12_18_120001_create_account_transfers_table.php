<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Matches POS_DEVELOPMENT_PLAN.md §3.2.8. This table is genuinely
     * append-only: it is written exactly once, in full, at creation
     * (§0.1 "Account Transfer Linking & Immutability") — no column is ever
     * updated afterward, and there is no "void" or correction workflow for
     * a transfer. `idempotency_key` is unique so a concurrent duplicate
     * submission resolves to exactly one row (§6.3 step 11).
     */
    public function up(): void
    {
        Schema::create('account_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('to_account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('description')->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->string('request_fingerprint', 64);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('transfer_date');
            $table->timestamp('created_at')->useCurrent();

            $table->index('from_account_id');
            $table->index('to_account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_transfers');
    }
};
