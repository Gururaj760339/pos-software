<?php

namespace Database\Factories;

use App\Models\Account;
use Illuminate\Database\Eloquent\Factories\Factory;

class AccountFactory extends Factory
{
    protected $model = Account::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->company().' Account',
            'type' => $this->faker->randomElement(['cash', 'bank', 'mobile_banking']),
            'account_number' => null,
            'opening_balance' => 0,
            'balance' => 0,
            'is_active' => true,
        ];
    }
}
