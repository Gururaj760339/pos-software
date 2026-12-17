<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Account Transfer workflow (POS_DEVELOPMENT_PLAN.md §6.3). `account_transfers`
 * is written exactly once, fully populated, and never updated afterward
 * (§0.1). A transfer always requires the source account to have sufficient
 * balance — this is checked unconditionally, regardless of
 * `settings.allow_negative_account_balance`, since that setting governs
 * debiting an account for a purchase/void, not moving the business's own
 * money between its own accounts (§0.1).
 */
class AccountTransferService
{
    /**
     * `$data` keys: from_account_id, to_account_id, amount, description
     * (nullable), idempotency_key.
     */
    public function transfer(array $data): AccountTransfer
    {
        // Normalized once, so the fingerprint and the ledger rows are built
        // from the exact same two-decimal string.
        $amount = $this->normalizedAmount($data['amount'] ?? null);
        $fingerprint = $this->computeFingerprint($data, $amount);

        $existing = AccountTransfer::where('idempotency_key', $data['idempotency_key'])->first();

        if ($existing) {
            return $this->resolveReplay($existing, $fingerprint);
        }

        try {
            return DB::transaction(function () use ($data, $amount, $fingerprint) {
                return $this->performTransfer($data, $amount, $fingerprint);
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if (! str_contains((string) $e->index, 'idempotency_key')) {
                throw $e;
            }

            // Lost the race: another request committed the same key first.
            // Re-read it and resolve as a normal replay/conflict (§6.3 step 11).
            $winning = AccountTransfer::where('idempotency_key', $data['idempotency_key'])->first();

            if (! $winning) {
                throw $e;
            }

            return $this->resolveReplay($winning, $fingerprint);
        }
    }

    /**
     * Same key + matching fingerprint = safe replay (no new rows written).
     * Same key + different fingerprint = rejected as a conflict (§0.1, §6.3 step 3).
     */
    private function resolveReplay(AccountTransfer $existing, string $fingerprint): AccountTransfer
    {
        if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['This idempotency key was already used for a different transfer request.'],
            ]);
        }

        return $existing;
    }

    private function performTransfer(array $data, string $amount, string $fingerprint): AccountTransfer
    {
        $fromId = (int) $data['from_account_id'];
        $toId = (int) $data['to_account_id'];
        $description = $this->normalizedDescription($data['description'] ?? null);

        // Lock both account rows in ascending id order, regardless of which
        // is "from" and which is "to" (§6.4), to prevent deadlock against a
        // simultaneous reverse-direction transfer between the same two accounts.
        $locked = Account::whereIn('id', [$fromId, $toId])
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $from = $locked->get($fromId);
        $to = $locked->get($toId);

        if (! $from || ! $from->is_active) {
            throw ValidationException::withMessages([
                'from_account_id' => ['The source account is not available for transfers.'],
            ]);
        }

        if (! $to || ! $to->is_active) {
            throw ValidationException::withMessages([
                'to_account_id' => ['The destination account is not available for transfers.'],
            ]);
        }

        // A transfer never overdraws its source, regardless of
        // settings.allow_negative_account_balance (§0.1).
        if (bccomp((string) $from->balance, $amount, Money::SCALE) < 0) {
            throw ValidationException::withMessages([
                'amount' => ['Insufficient balance in the source account.'],
            ]);
        }

        $transfer = AccountTransfer::create([
            'from_account_id' => $fromId,
            'to_account_id' => $toId,
            'amount' => $amount,
            'description' => $description,
            'idempotency_key' => $data['idempotency_key'],
            'request_fingerprint' => $fingerprint,
            'user_id' => auth()->id(),
            'transfer_date' => now()->toDateString(),
        ]);

        $fromNewBalance = bcsub((string) $from->balance, $amount, Money::SCALE);

        AccountTransaction::create([
            'account_id' => $fromId,
            'type' => 'out',
            'amount' => $amount,
            'balance_after' => $fromNewBalance,
            'description' => $description,
            'reference_type' => 'AccountTransfer',
            'reference_id' => $transfer->id,
            'account_transfer_id' => $transfer->id,
            'transfer_leg' => 'source',
            'user_id' => auth()->id(),
            'transaction_date' => now()->toDateString(),
        ]);

        $from->balance = $fromNewBalance;
        $from->save();

        $toNewBalance = bcadd((string) $to->balance, $amount, Money::SCALE);

        AccountTransaction::create([
            'account_id' => $toId,
            'type' => 'in',
            'amount' => $amount,
            'balance_after' => $toNewBalance,
            'description' => $description,
            'reference_type' => 'AccountTransfer',
            'reference_id' => $transfer->id,
            'account_transfer_id' => $transfer->id,
            'transfer_leg' => 'destination',
            'user_id' => auth()->id(),
            'transaction_date' => now()->toDateString(),
        ]);

        $to->balance = $toNewBalance;
        $to->save();

        activity()->causedBy(auth()->user())->performedOn($transfer)->log('account_transfer_completed');

        return $transfer->fresh();
    }

    /**
     * Canonicalizes exactly the fields that define "the same transfer
     * request" before hashing, so `100`, `100.0`, and `100.00` always
     * produce the identical fingerprint (§6.3 step 2). user/date are
     * deliberately excluded — a retried submission of the same payload by
     * the same user a moment later is still "the same request".
     */
    private function computeFingerprint(array $data, string $normalizedAmount): string
    {
        $canonical = [
            'from_account_id' => (int) $data['from_account_id'],
            'to_account_id' => (int) $data['to_account_id'],
            'amount' => $normalizedAmount,
            'description' => $this->normalizedDescription($data['description'] ?? null),
        ];

        return hash('sha256', json_encode($canonical));
    }

    /**
     * Rejects (never rounds) anything that is not a positive amount with at
     * most two decimal places, e.g. "1.005" or "10.999".
     */
    private function normalizedAmount(mixed $value): string
    {
        try {
            $amount = Money::normalize($value);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'amount' => ['The amount must be a positive amount with at most two decimal places.'],
            ]);
        }

        if (bccomp($amount, '0', Money::SCALE) <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['The amount must be at least 0.01.'],
            ]);
        }

        return $amount;
    }

    private function normalizedDescription(?string $description): ?string
    {
        $trimmed = trim((string) $description);

        return $trimmed === '' ? null : $trimmed;
    }
}
