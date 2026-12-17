<?php

namespace App\Http\Requests;

use App\Models\AccountTransfer;
use App\Rules\MonetaryAmount;
use Illuminate\Foundation\Http\FormRequest;

class AccountTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', AccountTransfer::class);
    }

    public function rules(): array
    {
        return [
            'from_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'to_account_id' => ['required', 'integer', 'exists:accounts,id', 'different:from_account_id'],
            'amount' => ['required', new MonetaryAmount(min: '0.01')],
            'description' => ['nullable', 'string', 'max:255'],
            // Client-generated (e.g. a UUID from resources/js/account-transfer.js),
            // so a retried/double-clicked submission of the same form carries
            // the same key and can be safely replayed rather than processed
            // twice (§0.1, §6.3).
            'idempotency_key' => ['required', 'string', 'max:100'],
        ];
    }
}
