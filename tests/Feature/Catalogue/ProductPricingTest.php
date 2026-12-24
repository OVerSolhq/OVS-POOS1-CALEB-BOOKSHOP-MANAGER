<?php

namespace Tests\Feature\Catalogue;

use App\Models\Product;
use App\Models\ProductPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_current_price_is_the_one_in_force(): void
    {
        $product = Product::factory()->create();

        ProductPrice::factory()->create([
            'product_id' => $product->id,
            'amount' => 1000,
            'effective_from' => now()->subDays(10),
            'effective_to' => now()->subDay(),
        ]);

        ProductPrice::factory()->create([
            'product_id' => $product->id,
            'amount' => 1500,
            'effective_from' => now()->subDay(),
        ]);

        $product->refresh();

        $this->assertSame(1500, $product->currentPrice()?->amount);
    }

    public function test_a_price_that_has_not_started_is_not_in_effect(): void
    {
        $price = ProductPrice::factory()->create([
            'effective_from' => now()->addDay(),
        ]);

        $this->assertFalse($price->isInEffect());
    }

    public function test_a_price_is_exposed_as_money(): void
    {
        $price = ProductPrice::factory()->create(['amount' => 150050, 'currency' => 'USD']);

        $this->assertSame('1500.50', $price->money()->decimal());
        $this->assertSame('$1,500.50', $price->money()->format());
    }
}
