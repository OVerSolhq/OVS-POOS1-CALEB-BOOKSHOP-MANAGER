<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    protected $model = StockMovement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'location_id' => Location::factory(),
            'type' => 'receipt',
            'quantity' => 1,
            'balance_after' => 1,
            'reference_type' => null,
            'reference_id' => null,
            'note' => null,
            'user_id' => null,
        ];
    }
}
