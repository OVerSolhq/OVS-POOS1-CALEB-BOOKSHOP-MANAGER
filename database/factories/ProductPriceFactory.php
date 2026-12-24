<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductPrice>
 */
class ProductPriceFactory extends Factory
{
    protected $model = ProductPrice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'amount' => fake()->numberBetween(100, 100000),
            'currency' => 'NGN',
            'effective_from' => now()->subDay(),
            'effective_to' => null,
            'is_active' => true,
            'created_by' => null,
        ];
    }
}
