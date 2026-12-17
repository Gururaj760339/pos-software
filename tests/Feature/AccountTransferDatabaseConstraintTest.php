<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * POS_DEVELOPMENT_PLAN.md §0.1/§3.2.7: the unique constraint on
 * (account_transfer_id, transfer_leg) is a schema-level backstop, not only
 * an application-level guarantee — a transfer can never end up with two
 * `source` rows or two `destination` rows, even if application logic were
 * ever buggy.
 */
class AccountTransferDatabaseConstraintTest extends TestCase
{
    use RefreshDatabase;

    private function baseTransferRow(Account $from, Account $to, User $user): array
    {
        $transfer = AccountTransfer::create([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => 10,
            'description' => null,
            'idempotency_key' => 'db-guard-'.uniqid(),
            'request_fingerprint' => hash('sha256', uniqid()),
            'user_id' => $user->id,
            'transfer_date' => now()->toDateString(),
        ]);

        return [
            'account_id' => $from->id,
            'type' => 'out',
            'amount' => 10,
            'balance_after' => 0,
            'reference_type' => 'AccountTransfer',
            'reference_id' => $transfer->id,
            'account_transfer_id' => $transfer->id,
            'transfer_leg' => 'source',
            'user_id' => $user->id,
            'transaction_date' => now()->toDateString(),
        ];
    }

    public function test_a_second_source_leg_for_the_same_transfer_is_rejected_by_the_database(): void
    {
        $user = User::factory()->create();
        $from = Account::factory()->create();
        $to = Account::factory()->create();

        $row = $this->baseTransferRow($from, $to, $user);

        AccountTransaction::create($row);

        $this->expectException(QueryException::class);

        try {
            AccountTransaction::create($row);
        } finally {
            $this->assertSame(1, AccountTransaction::where('account_transfer_id', $row['account_transfer_id'])->count());
        }
    }

    public function test_a_second_destination_leg_for_the_same_transfer_is_rejected_by_the_database(): void
    {
        $user = User::factory()->create();
        $from = Account::factory()->create();
        $to = Account::factory()->create();

        $row = $this->baseTransferRow($from, $to, $user);
        $destinationRow = array_merge($row, ['account_id' => $to->id, 'type' => 'in', 'transfer_leg' => 'destination']);

        AccountTransaction::create($destinationRow);

        $this->expectException(QueryException::class);

        try {
            AccountTransaction::create($destinationRow);
        } finally {
            $this->assertSame(1, AccountTransaction::where('account_transfer_id', $row['account_transfer_id'])
                ->where('transfer_leg', 'destination')
                ->count());
        }
    }

    public function test_source_and_destination_legs_of_the_same_transfer_coexist(): void
    {
        $user = User::factory()->create();
        $from = Account::factory()->create();
        $to = Account::factory()->create();

        $sourceRow = $this->baseTransferRow($from, $to, $user);
        $destinationRow = array_merge($sourceRow, ['account_id' => $to->id, 'type' => 'in', 'transfer_leg' => 'destination']);

        AccountTransaction::create($sourceRow);
        AccountTransaction::create($destinationRow);

        $this->assertSame(2, AccountTransaction::where('account_transfer_id', $sourceRow['account_transfer_id'])->count());
    }

    public function test_non_transfer_rows_are_unaffected_by_the_constraint(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            AccountTransaction::create([
                'account_id' => $account->id,
                'type' => 'in',
                'amount' => 5,
                'balance_after' => 5 * ($i + 1),
                'reference_type' => 'AccountOpeningBalance',
                'reference_id' => $account->id,
                'account_transfer_id' => null,
                'transfer_leg' => null,
                'user_id' => $user->id,
                'transaction_date' => now()->toDateString(),
            ]);
        }

        $this->assertSame(5, AccountTransaction::where('account_id', $account->id)->count());
    }
}
