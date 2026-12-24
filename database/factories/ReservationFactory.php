<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Product;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    protected $model = Reservation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'RES-'.strtoupper(fake()->unique()->bothify('########')),
            'product_id' => Product::factory(),
            'location_id' => Location::factory(),
            'quantity' => 1,
            'status' => 'active',
            'expires_at' => now()->addHours(2),
            'sale_id' => null,
            'user_id' => null,
            'notes' => null,
        ];
    }

    /**
     * A hold that has already run out.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'expires_at' => now()->subMinute(),
        ]);
    }
}
