<?php

namespace Tests\Feature;

use App\Models\AccountTransaction;
use App\Models\User;
use App\Services\AccountService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * POS_DEVELOPMENT_PLAN.md §6.1: opening balance generates its own ledger
 * row, and `accounts.balance` is always exactly the sum of its ledger.
 */
class AccountOpeningBalanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->actingAs($this->admin());
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_a_positive_opening_balance_creates_exactly_one_ledger_row_matching_the_cached_balance(): void
    {
        /** @var AccountService $service */
        $service = $this->app->make(AccountService::class);

        $account = $service->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => 500]);

        $this->assertSame(1, AccountTransaction::where('account_id', $account->id)->count());

        $movement = AccountTransaction::where('account_id', $account->id)->first();
        $this->assertSame('in', $movement->type);
        $this->assertSame('AccountOpeningBalance', $movement->reference_type);
        $this->assertSame('500.00', (string) $movement->amount);

        $this->assertSame('500.00', (string) $account->fresh()->balance);
    }

    public function test_a_zero_opening_balance_creates_no_ledger_row(): void
    {
        /** @var AccountService $service */
        $service = $this->app->make(AccountService::class);

        $account = $service->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => 0]);

        $this->assertSame(0, AccountTransaction::where('account_id', $account->id)->count());
        $this->assertSame('0.00', (string) $account->fresh()->balance);
    }

    public function test_an_absent_opening_balance_defaults_to_zero_with_no_ledger_row(): void
    {
        /** @var AccountService $service */
        $service = $this->app->make(AccountService::class);

        $account = $service->create(['name' => 'Cash', 'type' => 'cash']);

        $this->assertSame(0, AccountTransaction::where('account_id', $account->id)->count());
        $this->assertSame('0.00', (string) $account->fresh()->balance);
    }

    public function test_balance_always_equals_the_sum_of_its_ledger(): void
    {
        /** @var AccountService $service */
        $service = $this->app->make(AccountService::class);

        $account = $service->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => 250]);

        $ledgerSum = AccountTransaction::where('account_id', $account->id)
            ->selectRaw("SUM(CASE WHEN type = 'in' THEN amount ELSE -amount END) AS total")
            ->value('total');

        $this->assertSame((string) $account->fresh()->balance, number_format((float) $ledgerSum, 2, '.', ''));
    }

    public function test_update_never_touches_opening_balance_or_the_ledger(): void
    {
        /** @var AccountService $service */
        $service = $this->app->make(AccountService::class);

        $account = $service->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => 100]);

        $service->update($account, ['name' => 'Cash Renamed', 'type' => 'cash', 'account_number' => '12345']);

        $this->assertSame(1, AccountTransaction::where('account_id', $account->id)->count());
        $this->assertSame('100.00', (string) $account->fresh()->opening_balance);
        $this->assertSame('100.00', (string) $account->fresh()->balance);
    }
}
