<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AccountTransferService;
use App\Support\Money;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 3 Financial Integrity Corrections §1: monetary input is accepted as
 * a decimal string, normalized to exactly two decimals with bcmath, and
 * anything with more precision is rejected — never silently rounded.
 */
class MonetaryPrecisionTest extends TestCase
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

    private function account(string $openingBalance): Account
    {
        return app(AccountService::class)->create([
            'name' => 'Account-'.uniqid(),
            'type' => 'cash',
            'opening_balance' => $openingBalance,
        ]);
    }

    // --- Normalization rules ---

    public static function validAmounts(): array
    {
        return [
            'two decimals' => ['100.00', '100.00'],
            'one decimal' => ['100.5', '100.50'],
            'smallest unit' => ['0.01', '0.01'],
            'integer string' => ['100', '100.00'],
            'integer' => [100, '100.00'],
            'zero' => ['0', '0.00'],
            'leading zeros' => ['007.50', '7.50'],
            'decimal(12,2) maximum' => ['9999999999.99', '9999999999.99'],
        ];
    }

    #[DataProvider('validAmounts')]
    public function test_valid_amounts_normalize_to_exactly_two_decimals(mixed $input, string $expected): void
    {
        $this->assertTrue(Money::isValid($input));
        $this->assertSame($expected, Money::normalize($input));
    }

    public static function invalidAmounts(): array
    {
        return [
            'three decimals 1.005' => ['1.005'],
            'three decimals 10.999' => ['10.999'],
            'trailing zero third decimal' => ['1.000'],
            'letters' => ['abc'],
            'scientific notation' => ['1e3'],
            'hex' => ['0x1A'],
            'negative' => ['-5.00'],
            'explicit plus sign' => ['+5.00'],
            'empty string' => [''],
            'whitespace padded' => [' 100'],
            'thousands separator' => ['1,000.00'],
            'missing integer part' => ['.50'],
            'trailing decimal point' => ['100.'],
            'exceeds decimal(12,2)' => ['10000000000.00'],
            'float' => [1.5],
            'null' => [null],
            'array' => [['100']],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_amounts_are_rejected_instead_of_rounded(mixed $input): void
    {
        $this->assertFalse(Money::isValid($input));

        $this->expectException(InvalidArgumentException::class);
        Money::normalize($input);
    }

    // --- Opening balance (HTTP + service) ---

    public function test_an_opening_balance_with_one_decimal_is_stored_exactly_over_http(): void
    {
        $this->actingAs($this->admin())->post('/accounts', [
            'name' => 'Cash',
            'type' => 'cash',
            'opening_balance' => '100.5',
        ])->assertRedirect('/accounts');

        $account = Account::where('name', 'Cash')->firstOrFail();
        $this->assertSame('100.50', (string) $account->opening_balance);
        $this->assertSame('100.50', (string) $account->balance);
        $this->assertSame('100.50', (string) AccountTransaction::where('account_id', $account->id)->value('amount'));
    }

    public function test_the_largest_valid_opening_balance_is_stored_exactly_over_http(): void
    {
        $this->actingAs($this->admin())->post('/accounts', [
            'name' => 'Vault',
            'type' => 'bank',
            'opening_balance' => '9999999999.99',
        ])->assertRedirect('/accounts');

        $account = Account::where('name', 'Vault')->firstOrFail();
        $this->assertSame('9999999999.99', (string) $account->balance);
        $this->assertSame('9999999999.99', (string) AccountTransaction::where('account_id', $account->id)->value('balance_after'));
    }

    public static function rejectedOpeningBalances(): array
    {
        return [['1.005'], ['10.999'], ['abc'], ['1e3'], ['10000000000.00'], ['-50']];
    }

    #[DataProvider('rejectedOpeningBalances')]
    public function test_an_invalid_opening_balance_is_rejected_over_http(string $value): void
    {
        $this->actingAs($this->admin())->post('/accounts', [
            'name' => 'Cash',
            'type' => 'cash',
            'opening_balance' => $value,
        ])->assertSessionHasErrors('opening_balance');

        $this->assertDatabaseMissing('accounts', ['name' => 'Cash']);
        $this->assertSame(0, AccountTransaction::count());
    }

    public function test_the_service_rejects_an_over_precise_opening_balance(): void
    {
        $this->actingAs($this->admin());

        try {
            $this->account('1.005');
            $this->fail('Expected a ValidationException for 1.005.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('opening_balance', $e->errors());
        }

        $this->assertSame(0, Account::count());
        $this->assertSame(0, AccountTransaction::count());
    }

    // --- Transfers (HTTP + service) ---

    public static function rejectedTransferAmounts(): array
    {
        return [['1.005'], ['10.999'], ['abc'], ['1e1'], ['0'], ['0.00'], ['-1.00'], ['10000000000.00']];
    }

    #[DataProvider('rejectedTransferAmounts')]
    public function test_an_invalid_transfer_amount_is_rejected_over_http(string $value): void
    {
        $this->actingAs($this->admin());
        $from = $this->account('100.00');
        $to = $this->account('0');

        $this->post('/accounts/transfer', [
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => $value,
            'idempotency_key' => 'invalid-'.md5($value),
        ])->assertSessionHasErrors('amount');

        $this->assertSame(0, AccountTransfer::count());
        $this->assertSame('100.00', (string) $from->fresh()->balance);
        $this->assertSame('0.00', (string) $to->fresh()->balance);
    }

    #[DataProvider('rejectedTransferAmounts')]
    public function test_the_service_rejects_an_invalid_transfer_amount(string $value): void
    {
        $this->actingAs($this->admin());
        $from = $this->account('100.00');
        $to = $this->account('0');

        try {
            app(AccountTransferService::class)->transfer([
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount' => $value,
                'idempotency_key' => 'svc-invalid-'.md5($value),
            ]);
            $this->fail("Expected a ValidationException for amount {$value}.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $this->assertSame(0, AccountTransfer::count());
        $this->assertSame('100.00', (string) $from->fresh()->balance);
    }

    public function test_valid_transfer_amounts_are_applied_exactly_over_http(): void
    {
        $this->actingAs($this->admin());
        $from = $this->account('200.51');
        $to = $this->account('0');

        foreach (['100.00', '100.5', '0.01'] as $i => $amount) {
            $this->post('/accounts/transfer', [
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount' => $amount,
                'idempotency_key' => "valid-{$i}",
            ])->assertRedirect('/accounts');
        }

        $this->assertSame(3, AccountTransfer::count());
        $this->assertSame(['100.00', '100.50', '0.01'], AccountTransfer::orderBy('id')->pluck('amount')->map(fn ($a) => (string) $a)->all());
        $this->assertSame('0.00', (string) $from->fresh()->balance);
        $this->assertSame('200.51', (string) $to->fresh()->balance);
    }

    public function test_transfer_balances_stay_exact_across_many_small_transfers(): void
    {
        $this->actingAs($this->admin());
        $from = $this->account('1.00');
        $to = $this->account('0');

        $service = app(AccountTransferService::class);
        for ($i = 0; $i < 10; $i++) {
            $service->transfer([
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount' => '0.10',
                'idempotency_key' => "dime-{$i}",
            ]);
        }

        // 0.1 summed ten times in binary floating point is not exactly 1.0.
        $this->assertSame('0.00', (string) $from->fresh()->balance);
        $this->assertSame('1.00', (string) $to->fresh()->balance);
        $this->assertSame('0.00', (string) AccountTransaction::where('account_id', $from->id)->latest('id')->value('balance_after'));
    }

    public function test_the_sufficient_balance_check_is_exact_to_the_cent(): void
    {
        $this->actingAs($this->admin());
        $from = $this->account('10.00');
        $to = $this->account('0');
        $service = app(AccountTransferService::class);

        try {
            $service->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '10.01', 'idempotency_key' => 'over-by-a-cent']);
            $this->fail('Expected a ValidationException for 10.01 against a 10.00 balance.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $service->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '10', 'idempotency_key' => 'exact-balance']);

        $this->assertSame('0.00', (string) $from->fresh()->balance);
        $this->assertSame('10.00', (string) $to->fresh()->balance);
        $this->assertSame(1, AccountTransfer::count());
    }

    public function test_a_large_valid_transfer_is_applied_exactly(): void
    {
        $this->actingAs($this->admin());
        $from = $this->account('9999999999.99');
        $to = $this->account('0');

        app(AccountTransferService::class)->transfer([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => '9999999999.98',
            'idempotency_key' => 'large-1',
        ]);

        $this->assertSame('0.01', (string) $from->fresh()->balance);
        $this->assertSame('9999999999.98', (string) $to->fresh()->balance);
        $this->assertSame('9999999999.98', (string) AccountTransfer::first()->amount);
    }

    // --- Fingerprint consistency ---

    public static function equivalentAmounts(): array
    {
        return [
            'integer forms' => ['100', '100.00'],
            'one vs two decimals' => ['100.5', '100.50'],
            'int vs string' => [100, '100.0'],
            'leading zeros' => ['025.00', '25'],
        ];
    }

    #[DataProvider('equivalentAmounts')]
    public function test_equivalent_amount_formats_replay_as_the_same_transfer(mixed $first, mixed $second): void
    {
        $this->actingAs($this->admin());
        $from = $this->account('500.00');
        $to = $this->account('0');
        $service = app(AccountTransferService::class);

        $a = $service->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => $first, 'idempotency_key' => 'same-key']);
        $b = $service->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => $second, 'idempotency_key' => 'same-key']);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, AccountTransfer::count());
        $this->assertSame(2, AccountTransaction::where('reference_type', 'AccountTransfer')->count());
    }

    public function test_the_stored_fingerprint_is_built_from_the_normalized_amount(): void
    {
        $this->actingAs($this->admin());
        $from = $this->account('500.00');
        $to = $this->account('0');

        $transfer = app(AccountTransferService::class)->transfer([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => '100.5',
            'idempotency_key' => 'fp-1',
        ]);

        $expected = hash('sha256', json_encode([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => '100.50',
            'description' => null,
        ]));

        $this->assertSame($expected, $transfer->request_fingerprint);
        $this->assertSame('100.50', (string) $transfer->amount);
    }

    public function test_amounts_differing_by_one_cent_are_a_conflict_not_a_replay(): void
    {
        $this->actingAs($this->admin());
        $from = $this->account('500.00');
        $to = $this->account('0');
        $service = app(AccountTransferService::class);

        $service->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '100.50', 'idempotency_key' => 'cent-key']);

        try {
            $service->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '100.51', 'idempotency_key' => 'cent-key']);
            $this->fail('Expected an idempotency conflict.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('idempotency_key', $e->errors());
        }

        $this->assertSame(1, AccountTransfer::count());
        $this->assertSame('399.50', (string) $from->fresh()->balance);
    }
}
