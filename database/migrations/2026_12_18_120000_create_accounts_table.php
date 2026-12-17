<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Matches POS_DEVELOPMENT_PLAN.md §3.2.6. `balance` is a cached/derived
     * column — it must only ever be written inside the same transaction as
     * the account_transactions row that justifies the change (§3.1, enforced
     * in AccountService/AccountTransferService). `opening_balance` is kept
     * purely as a readable record of what was originally entered; it is
     * never read by balance calculations and is immutable after creation
     * (§6.0a).
     */
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('type', ['cash', 'bank', 'mobile_banking']);
            $table->string('account_number', 100)->nullable();
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->decimal('balance', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();

            $table->index('name');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
