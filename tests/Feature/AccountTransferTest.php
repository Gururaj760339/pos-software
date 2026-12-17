<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AccountTransferService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * POS_DEVELOPMENT_PLAN.md §6.3: Account Transfer workflow — immutability,
 * money conservation, balance floor, and idempotency (replay vs. conflict).
 */
class AccountTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function cashier(): User
    {
        $user = User::factory()->create();
        $user->assignRole('cashier');

        return $user;
    }

    private function accountWithBalance(int|string $amount): Account
    {
        /** @var AccountService $service */
        $service = $this->app->make(AccountService::class);

        return $service->create(['name' => 'Account-'.uniqid(), 'type' => 'cash', 'opening_balance' => $amount]);
    }

    // --- Authorization ---

    public function test_guest_is_redirected_from_the_transfer_form(): void
    {
        $this->get('/accounts/transfer')->assertRedirect('/login');
    }

    public function test_cashier_cannot_transfer_funds(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $from = $this->accountWithBalance(100);
        $to = $this->accountWithBalance(0);

        $this->actingAs($this->cashier())->post('/accounts/transfer', [
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => 10,
            'idempotency_key' => 'cashier-attempt-1',
        ])->assertForbidden();
    }

    public function test_admin_can_complete_a_transfer_over_http(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $from = $this->accountWithBalance(100);
        $to = $this->accountWithBalance(0);

        $this->post('/accounts/transfer', [
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => 40,
            'description' => 'Till to bank',
            'idempotency_key' => 'http-key-1',
        ])->assertRedirect('/accounts');

        $this->assertSame('60.00', (string) $from->fresh()->balance);
        $this->assertSame('40.00', (string) $to->fresh()->balance);
    }

    public function test_http_rejects_a_transfer_to_the_same_account(): void
    {
        $this->actingAs($this->admin());
        $account = $this->accountWithBalance(100);

        $this->post('/accounts/transfer', [
            'from_account_id' => $account->id,
            'to_account_id' => $account->id,
            'amount' => 10,
            'idempotency_key' => 'same-account-key',
        ])->assertSessionHasErrors('to_account_id');
    }

    // --- Core transfer / money conservation ---

    public function test_a_valid_transfer_moves_money_and_creates_two_linked_ledger_rows(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $from = $this->accountWithBalance(100);
        $to = $this->accountWithBalance(20);

        /** @var AccountTransferService $service */
        $service = $this->app->make(AccountTransferService::class);

        $transfer = $service->transfer([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => 30,
            'description' => 'Deposit to bank',
            'idempotency_key' => 'key-1',
        ]);

        $this->assertInstanceOf(AccountTransfer::class, $transfer);
        $this->assertSame('70.00', (string) $from->fresh()->balance);
        $this->assertSame('50.00', (string) $to->fresh()->balance);

        $rows = AccountTransaction::where('account_transfer_id', $transfer->id)->get();
        $this->assertCount(2, $rows);

        $source = $rows->firstWhere('transfer_leg', 'source');
        $destination = $rows->firstWhere('transfer_leg', 'destination');

        $this->assertSame('out', $source->type);
        $this->assertSame($from->id, $source->account_id);
        $this->assertSame('in', $destination->type);
        $this->assertSame($to->id, $destination->account_id);
        $this->assertSame((string) $source->amount, (string) $destination->amount);
    }

    public function test_the_two_linked_rows_always_net_to_zero(): void
    {
        $this->actingAs($this->admin());
        $from = $this->accountWithBalance(100);
        $to = $this->accountWithBalance(0);

        /** @var AccountTransferService $service */
        $service = $this->app->make(AccountTransferService::class);
        $transfer = $service->transfer([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => 40,
            'idempotency_key' => 'net-zero-1',
        ]);

        $net = AccountTransaction::where('account_transfer_id', $transfer->id)
            ->selectRaw("SUM(CASE WHEN type = 'in' THEN amount ELSE -amount END) AS net")
            ->value('net');

        $this->assertSame('0.00', number_format((float) $net, 2, '.', ''));
    }

    public function test_a_transfer_never_overdraws_its_source(): void
    {
        $this->actingAs($this->admin());
        $from = $this->accountWithBalance(10);
        $to = $this->accountWithBalance(0);

        /** @var AccountTransferService $service */
        $service = $this->app->make(AccountTransferService::class);

        try {
            $service->transfer([
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount' => 50,
                'idempotency_key' => 'overdraw-1',
            ]);
            $this->fail('Expected a ValidationException for insufficient balance.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $this->assertSame('10.00', (string) $from->fresh()->balance);
        $this->assertSame('0.00', (string) $to->fresh()->balance);
        $this->assertSame(0, AccountTransfer::count());
    }

    // --- Idempotency: replay vs conflict vs concurrent duplicate ---

    public function test_the_same_key_and_payload_replays_safely_without_a_second_transfer(): void
    {
        $this->actingAs($this->admin());
        $from = $this->accountWithBalance(100);
        $to = $this->accountWithBalance(0);

        /** @var AccountTransferService $service */
        $service = $this->app->make(AccountTransferService::class);

        $payload = [
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => 25,
            'description' => 'Rent',
            'idempotency_key' => 'replay-key-1',
        ];

        $first = $service->transfer($payload);
        $second = $service->transfer($payload);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, AccountTransfer::count());
        $this->assertSame('75.00', (string) $from->fresh()->balance);
        $this->assertSame('25.00', (string) $to->fresh()->balance);
    }

    public function test_the_same_key_normalizes_equivalent_amount_formatting_as_an_identical_fingerprint(): void
    {
        $this->actingAs($this->admin());
        $from = $this->accountWithBalance(100);
        $to = $this->accountWithBalance(0);

        /** @var AccountTransferService $service */
        $service = $this->app->make(AccountTransferService::class);

        $first = $service->transfer([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => '20',
            'idempotency_key' => 'fmt-key-1',
        ]);

        $second = $service->transfer([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => '20.00',
            'idempotency_key' => 'fmt-key-1',
        ]);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, AccountTransfer::count());
    }

    public function test_the_same_key_with_a_different_payload_is_rejected_as_a_conflict(): void
    {
        $this->actingAs($this->admin());
        $from = $this->accountWithBalance(100);
        $to = $this->accountWithBalance(0);

        /** @var AccountTransferService $service */
        $service = $this->app->make(AccountTransferService::class);

        $service->transfer([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => 10,
            'idempotency_key' => 'conflict-key-1',
        ]);

        try {
            $service->transfer([
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount' => 99,
                'idempotency_key' => 'conflict-key-1',
            ]);
            $this->fail('Expected a ValidationException for the mismatched idempotency key reuse.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('idempotency_key', $e->errors());
        }

        $this->assertSame(1, AccountTransfer::count());
        $this->assertSame('90.00', (string) $from->fresh()->balance);
    }

    public function test_a_concurrent_duplicate_submission_resolves_to_exactly_one_transfer(): void
    {
        $this->actingAs($this->admin());
        $from = $this->accountWithBalance(100);
        $to = $this->accountWithBalance(0);

        // Simulates a second request winning the race by inserting the
        // competing row directly (bypassing the service's own idempotency
        // lookup), then confirms the service's own attempt catches the
        // resulting unique-constraint violation and replays the winner
        // instead of erroring or double-processing (§6.3 step 11).
        $winning = AccountTransfer::create([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => 15,
            'description' => null,
            'idempotency_key' => 'race-key-1',
            'request_fingerprint' => hash('sha256', json_encode([
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount' => '15.00',
                'description' => null,
            ])),
            'user_id' => $this->admin()->id,
            'transfer_date' => now()->toDateString(),
        ]);

        /** @var AccountTransferService $service */
        $service = $this->app->make(AccountTransferService::class);

        $result = $service->transfer([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => 15,
            'idempotency_key' => 'race-key-1',
        ]);

        $this->assertSame($winning->id, $result->id);
        $this->assertSame(1, AccountTransfer::count());
    }

    public function test_opposite_direction_transfers_between_the_same_two_accounts_both_succeed(): void
    {
        $this->actingAs($this->admin());
        $a = $this->accountWithBalance(100);
        $b = $this->accountWithBalance(100);

        /** @var AccountTransferService $service */
        $service = $this->app->make(AccountTransferService::class);

        $service->transfer(['from_account_id' => $a->id, 'to_account_id' => $b->id, 'amount' => 30, 'idempotency_key' => 'dir-1']);
        $service->transfer(['from_account_id' => $b->id, 'to_account_id' => $a->id, 'amount' => 10, 'idempotency_key' => 'dir-2']);

        $this->assertSame('80.00', (string) $a->fresh()->balance);
        $this->assertSame('120.00', (string) $b->fresh()->balance);
        $this->assertSame(2, AccountTransfer::count());
    }

    // --- Immutability ---

    public function test_a_transfer_row_is_never_updated_after_creation(): void
    {
        $this->actingAs($this->admin());
        $from = $this->accountWithBalance(100);
        $to = $this->accountWithBalance(0);

        /** @var AccountTransferService $service */
        $service = $this->app->make(AccountTransferService::class);
        $transfer = $service->transfer([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => 5,
            'idempotency_key' => 'immutable-1',
        ]);

        $this->assertArrayNotHasKey('updated_at', $transfer->getAttributes());
    }
}
