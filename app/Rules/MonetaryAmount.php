<?php

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MonetaryAmount implements ValidationRule
{
    public function __construct(private readonly string $min = '0.00')
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! Money::isValid($value)) {
            $fail('The :attribute must be a non-negative amount with at most two decimal places.');

            return;
        }

        if (bccomp(Money::normalize($value), $this->min, Money::SCALE) < 0) {
            $fail("The :attribute must be at least {$this->min}.");
        }
    }
}
