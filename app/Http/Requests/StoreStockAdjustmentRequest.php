<?php

namespace App\Http\Requests;

use App\Models\StockAdjustment;
use App\Rules\StockQuantity;
use App\Services\StockAdjustmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', StockAdjustment::class);
    }

    /**
     * The negative-stock guard is not checked here: it is only race-safe
     * against the locked product row, so StockAdjustmentService enforces it.
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'type' => ['required', 'string', Rule::in(StockAdjustmentService::TYPES)],
            'quantity' => ['required', new StockQuantity(min: '0.001')],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
