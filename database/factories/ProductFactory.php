<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'category_id' => null,
            'name' => $this->faker->unique()->words(3, true),
            'sku' => $this->faker->unique()->bothify('SKU-####??'),
            'barcode' => $this->faker->unique()->numerify('############'),
            'unit' => 'pcs',
            'cost_price' => $this->faker->randomFloat(2, 1, 100),
            'selling_price' => $this->faker->randomFloat(2, 1, 100),
            'tax_rate' => 0,
            'reorder_level' => 0,
            'current_stock' => 0,
            'is_active' => true,
        ];
    }
}
