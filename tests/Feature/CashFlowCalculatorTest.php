<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\User;
use App\Services\CashFlowCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * POS_DEVELOPMENT_PLAN.md §6.10: reproduces the plan's own worked example
 * so the shared calculator's formulas are verified against a known-correct
 * result, not just re-derived ad hoc.
 */
class CashFlowCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_matches_the_plans_worked_example(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create();
        $today = now()->toDateString();

        $row = fn (array $overrides) => AccountTransaction::create(array_merge([
            'account_id' => $account->id,
            'balance_after' => 0,
            'reference_id' => 1,
            'account_transfer_id' => null,
            'transfer_leg' => null,
            'user_id' => $user->id,
            'transaction_date' => $today,
        ], $overrides));

        // Three sales: 100, 150 (later voided), 200.
        $row(['type' => 'in', 'amount' => 100, 'reference_type' => 'Sale']);
        $row(['type' => 'in', 'amount' => 150, 'reference_type' => 'Sale']);
        $row(['type' => 'in', 'amount' => 200, 'reference_type' => 'Sale']);
        $row(['type' => 'out', 'amount' => 150, 'reference_type' => 'SaleVoidReversal']);

        // Two purchases: 80, 120 (neither voided).
        $row(['type' => 'out', 'amount' => 80, 'reference_type' => 'Purchase']);
        $row(['type' => 'out', 'amount' => 120, 'reference_type' => 'Purchase']);

        // One internal transfer of 50 (both legs).
        $row(['type' => 'out', 'amount' => 50, 'reference_type' => 'AccountTransfer']);
        $row(['type' => 'in', 'amount' => 50, 'reference_type' => 'AccountTransfer']);

        // One opening balance of 500.
        $row(['type' => 'in', 'amount' => 500, 'reference_type' => 'AccountOpeningBalance']);

        $calculator = new CashFlowCalculator();
        $summary = $calculator->summary(now()->startOfDay(), now()->endOfDay());

        $this->assertSame(450.0, $summary['gross_sales']);
        $this->assertSame(150.0, $summary['sales_void_reversals']);
        $this->assertSame(300.0, $summary['net_sales_income']);
        $this->assertSame(200.0, $summary['gross_purchases']);
        $this->assertSame(0.0, $summary['purchase_void_reversals']);
        $this->assertSame(200.0, $summary['net_purchase_expense']);
        $this->assertSame(100.0, $summary['net_operating_cash_flow']);
        $this->assertSame(50.0, $summary['internal_transfers']);
        $this->assertSame(500.0, $summary['starting_balances']);
    }

    public function test_rows_outside_the_date_range_are_excluded(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create();

        AccountTransaction::create([
            'account_id' => $account->id,
            'type' => 'in',
            'amount' => 999,
            'balance_after' => 999,
            'reference_type' => 'Sale',
            'reference_id' => 1,
            'user_id' => $user->id,
            'transaction_date' => now()->subDays(30)->toDateString(),
        ]);

        $calculator = new CashFlowCalculator();
        $summary = $calculator->summary(now()->startOfDay(), now()->endOfDay());

        $this->assertSame(0.0, $summary['gross_sales']);
    }
}
