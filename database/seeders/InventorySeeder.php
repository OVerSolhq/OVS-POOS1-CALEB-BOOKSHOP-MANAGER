<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockLevel;
use App\Services\InventoryService;
use Illuminate\Database\Seeder;

/**
 * Opening stock for the demonstration catalogue. Safe to run more than once:
 * a title that already has a stock record is left alone.
 */
class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $inventory = app(InventoryService::class);
        $location = Location::query()->where('code', 'MAIN')->firstOrFail();

        $quantities = [
            'OVS-LIT-FIC-001' => 18,
            'OVS-LIT-FIC-002' => 12,
            'OVS-LIT-FIC-003' => 7,
            'OVS-LIT-POE-001' => 9,
            'OVS-NON-001' => 6,
            'OVS-NON-002' => 11,
            'OVS-CHI-001' => 24,
            'OVS-ACA-001' => 5,
            'OVS-ACA-002' => 8,
            'OVS-LIT-001' => 15,
        ];

        foreach ($quantities as $sku => $quantity) {
            $product = Product::query()->where('sku', $sku)->first();

            if (! $product) {
                continue;
            }

            $existing = StockLevel::query()
                ->where('product_id', $product->id)
                ->where('location_id', $location->id)
                ->first();

            if ($existing) {
                continue;
            }

            $inventory->receive($product, $location, $quantity, 'Opening stock');
        }
    }
}
