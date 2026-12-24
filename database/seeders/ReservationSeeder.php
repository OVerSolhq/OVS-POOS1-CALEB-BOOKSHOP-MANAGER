<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Product;
use App\Models\Reservation;
use App\Services\ReservationService;
use Illuminate\Database\Seeder;

/**
 * A few live holds so a fresh install has something to show on the
 * reservations screen. Safe to run more than once: nothing is duplicated.
 */
class ReservationSeeder extends Seeder
{
    public function run(): void
    {
        $reservations = app(ReservationService::class);
        $location = Location::query()->where('code', 'MAIN')->firstOrFail();

        foreach ($this->holds() as $hold) {
            $product = Product::query()->where('sku', $hold['sku'])->first();

            if (! $product) {
                continue;
            }

            $alreadyHeld = Reservation::query()
                ->where('product_id', $product->id)
                ->where('location_id', $location->id)
                ->where('status', 'active')
                ->exists();

            if ($alreadyHeld) {
                continue;
            }

            $reservations->reserve(
                $product,
                $location,
                $hold['quantity'],
                $hold['customer'],
                $hold['phone'],
                now()->addHours($hold['hours']),
                $hold['notes'],
            );
        }
    }

    /**
     * @return array<int, array{sku: string, quantity: int, customer: string|null, phone: string|null, hours: int, notes: string|null}>
     */
    protected function holds(): array
    {
        return [
            [
                'sku' => 'OVS-LIT-FIC-001',
                'quantity' => 1,
                'customer' => 'Amaka Obi',
                'phone' => '0803 000 4321',
                'hours' => 72,
                'notes' => 'Collecting on Saturday.',
            ],
            [
                'sku' => 'OVS-NON-001',
                'quantity' => 2,
                'customer' => 'Emeka Nwosu',
                'phone' => '0805 111 7788',
                'hours' => 48,
                'notes' => null,
            ],
            [
                'sku' => 'OVS-CHI-001',
                'quantity' => 1,
                'customer' => null,
                'phone' => null,
                'hours' => 24,
                'notes' => 'Counter hold, customer called ahead.',
            ],
        ];
    }
}
