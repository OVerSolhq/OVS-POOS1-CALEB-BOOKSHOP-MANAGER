<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('??-####')),
            'name' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'status' => 'active',
            'archived_at' => null,
        ];
    }

    /**
     * An archived product.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'archived',
            'archived_at' => now(),
        ]);
    }
}
