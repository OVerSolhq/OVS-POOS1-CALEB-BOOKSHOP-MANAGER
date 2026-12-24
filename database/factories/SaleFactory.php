<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    protected $model = Sale::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'SALE-'.strtoupper(fake()->unique()->bothify('########')),
            'channel' => 'walk_in',
            'status' => 'pending',
            'idempotency_key' => fake()->unique()->uuid(),
            'location_id' => Location::factory(),
            'customer_name' => fake()->name(),
            'customer_phone' => fake()->numerify('+234##########'),
            'currency' => 'NGN',
            'subtotal' => 0,
            'discount' => 0,
            'tax' => 0,
            'total' => 0,
            'notes' => null,
            'user_id' => null,
            'completed_at' => null,
            'voided_at' => null,
        ];
    }

    /**
     * A completed sale.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'completed',
            'completed_at' => now(),
        ]);
    }
}
