<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AccountTransferService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 3 Financial Integrity Corrections §2: an account can have at most
 * one `AccountOpeningBalance` account_transactions row, enforced by a unique
 * index on the `opening_balance_guard` generated column — not merely by
 * application logic. Duplicates are attempted with raw inserts so the
 * database itself, not the service, is what is being tested.
 */
class AccountOpeningBalanceDatabaseGuardTest extends TestCase
{
    use RefreshDatabase;

    private function row(Account $account, User $user, array $overrides = []): array
    {
        return array_merge([
            'account_id' => $account->id,
            'type' => 'in',
            'amount' => '100.00',
            'balance_after' => '100.00',
            'description' => 'Opening Balance',
            'reference_type' => 'AccountOpeningBalance',
            'reference_id' => $account->id,
            'account_transfer_id' => null,
            'transfer_leg' => null,
            'user_id' => $user->id,
            'transaction_date' => now()->toDateString(),
        ], $overrides);
    }

    public function test_a_second_opening_balance_row_for_the_same_account_is_rejected_by_the_database(): void
    {
        $account = Account::factory()->create();
        $user = User::factory()->create();

        DB::table('account_transactions')->insert($this->row($account, $user));

        try {
            DB::table('account_transactions')->insert($this->row($account, $user, ['amount' => '5.00']));
            $this->fail('Expected the database to reject a duplicate opening balance row.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertStringContainsString('opening_balance_guard', (string) $e->index);
        }

        $this->assertSame(1, AccountTransaction::where('account_id', $account->id)
            ->where('reference_type', 'AccountOpeningBalance')
            ->count());
    }

    public function test_a_duplicate_is_rejected_even_after_the_account_was_created_through_the_service(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();
        $this->actingAs($user);

        $account = app(AccountService::class)->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => '250.00']);

        $this->expectException(UniqueConstraintViolationException::class);

        try {
            DB::table('account_transactions')->insert($this->row($account, $user));
        } finally {
            $this->assertSame('250.00', (string) $account->fresh()->balance);
            $this->assertSame(1, AccountTransaction::where('account_id', $account->id)->count());
        }
    }

    public function test_opening_balance_rows_for_different_accounts_do_not_collide(): void
    {
        $user = User::factory()->create();
        $a = Account::factory()->create();
        $b = Account::factory()->create();

        DB::table('account_transactions')->insert($this->row($a, $user));
        DB::table('account_transactions')->insert($this->row($b, $user));

        $this->assertSame(2, AccountTransaction::where('reference_type', 'AccountOpeningBalance')->count());
    }

    public function test_multiple_ordinary_rows_for_the_same_account_remain_valid(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create();

        DB::table('account_transactions')->insert($this->row($account, $user));

        foreach ([1, 2, 3] as $saleId) {
            DB::table('account_transactions')->insert($this->row($account, $user, [
                'description' => null,
                'reference_type' => 'Sale',
                'reference_id' => $saleId,
            ]));
        }

        DB::table('account_transactions')->insert($this->row($account, $user, [
            'description' => null,
            'reference_type' => null,
            'reference_id' => null,
        ]));

        $this->assertSame(5, AccountTransaction::where('account_id', $account->id)->count());
    }

    public function test_multiple_transfers_for_the_same_account_remain_valid(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create());

        $accounts = app(AccountService::class);
        $from = $accounts->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => '100.00']);
        $to = $accounts->create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => '50.00']);

        $transfers = app(AccountTransferService::class);
        foreach (['t-1', 't-2', 't-3'] as $key) {
            $transfers->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '10.00', 'idempotency_key' => $key]);
        }

        $this->assertSame(3, AccountTransaction::where('account_id', $from->id)->where('reference_type', 'AccountTransfer')->count());
        $this->assertSame(3, AccountTransaction::where('account_id', $to->id)->where('reference_type', 'AccountTransfer')->count());
        $this->assertSame('70.00', (string) $from->fresh()->balance);
        $this->assertSame('80.00', (string) $to->fresh()->balance);
    }

    public function test_a_zero_opening_balance_still_creates_no_ledger_row(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create());

        $account = app(AccountService::class)->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => '0']);

        $this->assertSame(0, AccountTransaction::where('account_id', $account->id)->count());
        $this->assertSame('0.00', (string) $account->balance);
    }

    public function test_the_guard_column_is_the_account_id_for_opening_rows_and_null_otherwise(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create();

        $openingId = DB::table('account_transactions')->insertGetId($this->row($account, $user));
        $saleId = DB::table('account_transactions')->insertGetId($this->row($account, $user, [
            'reference_type' => 'Sale',
            'reference_id' => 1,
        ]));

        $this->assertSame($account->id, (int) DB::table('account_transactions')->where('id', $openingId)->value('opening_balance_guard'));
        $this->assertNull(DB::table('account_transactions')->where('id', $saleId)->value('opening_balance_guard'));
    }

    public function test_the_schema_has_a_stored_generated_column_with_a_unique_index(): void
    {
        $ddl = DB::select('SHOW CREATE TABLE account_transactions')[0]->{'Create Table'};

        $this->assertMatchesRegularExpression('/`opening_balance_guard` bigint unsigned GENERATED ALWAYS AS .+ STORED/', $ddl);
        $this->assertStringContainsString('UNIQUE KEY `account_transactions_opening_balance_guard_unique` (`opening_balance_guard`)', $ddl);
    }
}
