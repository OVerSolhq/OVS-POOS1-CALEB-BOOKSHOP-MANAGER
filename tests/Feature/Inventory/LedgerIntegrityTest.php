<?php

namespace Tests\Feature\Inventory;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class LedgerIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_ledger_sum_equals_the_materialised_balance(): void
    {
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $this->recordMovement($product, $location, 'receipt', 10);
        $this->recordMovement($product, $location, 'adjustment', -2);
        $this->recordMovement($product, $location, 'sale', -3);

        $level = StockLevel::factory()->create([
            'product_id' => $product->id,
            'location_id' => $location->id,
            'quantity' => 5,
        ]);

        $ledgerSum = (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->sum('quantity');

        $this->assertSame(5, $ledgerSum);
        $this->assertSame($ledgerSum, $level->quantity);
    }

    public function test_each_movement_records_the_balance_after_it(): void
    {
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $this->recordMovement($product, $location, 'receipt', 10);
        $this->recordMovement($product, $location, 'sale', -4);

        $movements = StockMovement::query()
            ->where('product_id', $product->id)
            ->orderBy('id')
            ->get();

        $this->assertSame(10, $movements[0]->balance_after);
        $this->assertSame(6, $movements[1]->balance_after);
    }

    public function test_movements_for_different_products_are_kept_apart(): void
    {
        $product = Product::factory()->create();
        $other = Product::factory()->create();
        $location = Location::factory()->create();

        $this->recordMovement($product, $location, 'receipt', 10);
        $this->recordMovement($other, $location, 'receipt', 3);

        $this->assertSame(10, (int) StockMovement::query()->where('product_id', $product->id)->sum('quantity'));
        $this->assertSame(3, (int) StockMovement::query()->where('product_id', $other->id)->sum('quantity'));
    }

    public function test_stock_movements_cannot_be_modified(): void
    {
        $movement = StockMovement::factory()->create();

        $this->expectException(LogicException::class);

        $movement->update(['quantity' => 99]);
    }

    public function test_stock_movements_cannot_be_deleted(): void
    {
        $movement = StockMovement::factory()->create();

        $this->expectException(LogicException::class);

        $movement->delete();
    }

    private function recordMovement(Product $product, Location $location, string $type, int $quantity): StockMovement
    {
        $balance = (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->sum('quantity') + $quantity;

        return StockMovement::create([
            'product_id' => $product->id,
            'location_id' => $location->id,
            'type' => $type,
            'quantity' => $quantity,
            'balance_after' => $balance,
        ]);
    }
}
