<?php

namespace App\Http\Requests;

use App\Models\Account;
use App\Rules\MonetaryAmount;
use Illuminate\Foundation\Http\FormRequest;

class StoreAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Account::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:cash,bank,mobile_banking'],
            'account_number' => ['nullable', 'string', 'max:100'],
            // Negative opening balances are rejected — MVP does not support
            // an account starting in debt (§0.1).
            'opening_balance' => ['nullable', new MonetaryAmount()],
        ];
    }
}
