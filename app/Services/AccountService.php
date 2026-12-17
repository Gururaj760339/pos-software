<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Business logic for accounts, including the opening-balance ledger
 * workflow (POS_DEVELOPMENT_PLAN.md §6.1). This is the ONLY code path that
 * is ever allowed to write an `AccountOpeningBalance` account_transactions
 * row — update() never touches the ledger or `opening_balance` at all,
 * which is what keeps opening_balance immutable after creation (§6.0a).
 */
class AccountService
{
    public function create(array $data): Account
    {
        return DB::transaction(function () use ($data) {
            $openingBalance = (float) ($data['opening_balance'] ?? 0);

            $account = Account::create([
                'name' => $data['name'],
                'type' => $data['type'],
                'account_number' => $data['account_number'] ?? null,
                'opening_balance' => $openingBalance,
                'balance' => 0,
                'is_active' => true,
            ]);

            if ($openingBalance > 0) {
                AccountTransaction::create([
                    'account_id' => $account->id,
                    'type' => 'in',
                    'amount' => $openingBalance,
                    'balance_after' => $openingBalance,
                    'description' => 'Opening Balance',
                    'reference_type' => 'AccountOpeningBalance',
                    'reference_id' => $account->id,
                    'user_id' => auth()->id(),
                    'transaction_date' => now()->toDateString(),
                ]);

                $account->balance = $openingBalance;
                $account->save();
            }

            activity()->causedBy(auth()->user())->performedOn($account)->log('account_created');

            return $account->fresh();
        });
    }

    /**
     * Never touches `opening_balance`, `balance`, or account_transactions —
     * those are set exactly once, at creation, and otherwise only ever
     * change via the ledger-backed workflows (§6.0a).
     */
    public function update(Account $account, array $data): Account
    {
        $account->fill([
            'name' => $data['name'],
            'type' => $data['type'],
            'account_number' => $data['account_number'] ?? null,
        ]);

        $account->save();

        activity()->causedBy(auth()->user())->performedOn($account)->log('account_updated');

        return $account->fresh();
    }

    /**
     * Deactivate + soft delete. Never a hard delete — account_transactions
     * rows referencing this account must always remain resolvable (§3.1),
     * mirroring the Product deactivation pattern from Phase 2.
     */
    public function deactivate(Account $account): void
    {
        $account->is_active = false;
        $account->save();
        $account->delete();

        activity()->causedBy(auth()->user())->performedOn($account)->log('account_deactivated');
    }

    public function reactivate(Account $account): void
    {
        $account->restore();
        $account->is_active = true;
        $account->save();

        activity()->causedBy(auth()->user())->performedOn($account)->log('account_reactivated');
    }
}
