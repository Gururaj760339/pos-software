<?php

namespace App\Rules;

use App\Support\Quantity;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class StockQuantity implements ValidationRule
{
    public function __construct(private readonly string $min = '0.000')
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! Quantity::isValid($value)) {
            $fail('The :attribute must be a non-negative quantity with at most three decimal places.');

            return;
        }

        if (bccomp(Quantity::normalize($value), $this->min, Quantity::SCALE) < 0) {
            $fail("The :attribute must be at least {$this->min}.");
        }
    }
}
