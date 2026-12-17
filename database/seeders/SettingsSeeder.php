<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SettingsSeeder extends Seeder
{
    /**
     * Seed the single settings row (id = 1 by convention, per the plan's §3.2.3).
     */
    public function run(): void
    {
        DB::table('settings')->updateOrInsert(
            ['id' => 1],
            [
                'business_name' => config('app.name', 'POS Software'),
                'currency_code' => 'USD',
                'currency_symbol' => '$',
                'default_tax_rate' => 0,
                'allow_negative_stock' => false,
                'allow_negative_account_balance' => false,
                'invoice_prefix' => 'INV-',
                'purchase_invoice_prefix' => 'PUR-',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
