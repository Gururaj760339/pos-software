<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Deliberately has NO `opening_balance` field — opening_balance is
 * immutable after creation (§6.0a). Omitting it here, the same way
 * UpdateProductRequest omits `initial_stock`, is what makes an
 * accidental or malicious opening-balance change structurally impossible
 * through the update path.
 */
class UpdateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('account'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:cash,bank,mobile_banking'],
            'account_number' => ['nullable', 'string', 'max:100'],
        ];
    }
}
