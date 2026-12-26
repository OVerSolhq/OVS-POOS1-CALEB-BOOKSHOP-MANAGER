<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SalesService;
use Illuminate\Database\Seeder;

/**
 * A few sales so a fresh install has something to show on the sales screen.
 * Safe to run more than once: nothing is booked twice.
 */
class SaleSeeder extends Seeder
{
    public function run(): void
    {
        if (Sale::query()->exists()) {
            return;
        }

        $sales = app(SalesService::class);
        $location = Location::query()->where('code', 'MAIN')->firstOrFail();

        foreach ($this->sales() as $entry) {
            $product = Product::query()->where('sku', $entry['sku'])->first();

            if (! $product || $product->currentPrice() === null) {
                continue;
            }

            if ($product->availableAt($location) < $entry['quantity']) {
                continue;
            }

            $sales->record(
                $location,
                [
                    ['product_id' => $product->id, 'quantity' => $entry['quantity']],
                ],
                $entry['channel'],
                $entry['customer'],
                $entry['phone'],
                $entry['key'],
            );
        }
    }

    /**
     * @return array<int, array{sku: string, quantity: int, channel: string, customer: string|null, phone: string|null, key: string}>
     */
    protected function sales(): array
    {
        return [
            [
                'sku' => 'OVS-LIT-FIC-002',
                'quantity' => 1,
                'channel' => 'walk_in',
                'customer' => 'Amaka Obi',
                'phone' => '0803 000 4321',
                'key' => 'demo-sale-1',
            ],
            [
                'sku' => 'OVS-CHI-001',
                'quantity' => 2,
                'channel' => 'walk_in',
                'customer' => null,
                'phone' => null,
                'key' => 'demo-sale-2',
            ],
            [
                'sku' => 'OVS-NON-002',
                'quantity' => 1,
                'channel' => 'order',
                'customer' => 'Emeka Nwosu',
                'phone' => '0805 111 7788',
                'key' => 'demo-sale-3',
            ],
        ];
    }
}
