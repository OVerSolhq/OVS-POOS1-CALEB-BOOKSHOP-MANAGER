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
            'on_hand' => 5,
            'reserved' => 0,
        ]);

        $ledgerSum = (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->sum('on_hand_delta');

        $this->assertSame(5, $ledgerSum);
        $this->assertSame($ledgerSum, $level->on_hand);
        $this->assertSame(0, $level->reserved);
        $this->assertSame(5, $level->available());
    }

    public function test_each_movement_records_the_on_hand_after_it(): void
    {
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $this->recordMovement($product, $location, 'receipt', 10);
        $this->recordMovement($product, $location, 'sale', -4);

        $movements = StockMovement::query()
            ->where('product_id', $product->id)
            ->orderBy('id')
            ->get();

        $this->assertSame(10, $movements[0]->on_hand_after);
        $this->assertSame(6, $movements[1]->on_hand_after);
    }

    public function test_each_movement_records_the_reserved_after_it(): void
    {
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $this->recordMovement($product, $location, 'receipt', 10);
        $this->recordMovement($product, $location, 'reservation_hold', 0, 3);

        $movements = StockMovement::query()
            ->where('product_id', $product->id)
            ->orderBy('id')
            ->get();

        $this->assertSame(0, $movements[0]->reserved_after);
        $this->assertSame(3, $movements[1]->reserved_after);
        $this->assertSame(10, $movements[1]->on_hand_after);
        $this->assertSame(7, $movements[1]->availableAfter());
    }

    public function test_movements_for_different_products_are_kept_apart(): void
    {
        $product = Product::factory()->create();
        $other = Product::factory()->create();
        $location = Location::factory()->create();

        $this->recordMovement($product, $location, 'receipt', 10);
        $this->recordMovement($other, $location, 'receipt', 3);

        $this->assertSame(10, (int) StockMovement::query()->where('product_id', $product->id)->sum('on_hand_delta'));
        $this->assertSame(3, (int) StockMovement::query()->where('product_id', $other->id)->sum('on_hand_delta'));
    }

    public function test_stock_movements_cannot_be_modified(): void
    {
        $movement = StockMovement::factory()->create();

        $this->expectException(LogicException::class);

        $movement->update(['on_hand_delta' => 99]);
    }

    public function test_stock_movements_cannot_be_deleted(): void
    {
        $movement = StockMovement::factory()->create();

        $this->expectException(LogicException::class);

        $movement->delete();
    }

    private function recordMovement(Product $product, Location $location, string $type, int $onHandDelta, int $reservedDelta = 0): StockMovement
    {
        $onHand = (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->sum('on_hand_delta') + $onHandDelta;

        $reserved = (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->sum('reserved_delta') + $reservedDelta;

        return StockMovement::create([
            'product_id' => $product->id,
            'location_id' => $location->id,
            'type' => $type,
            'on_hand_delta' => $onHandDelta,
            'on_hand_after' => $onHand,
            'reserved_delta' => $reservedDelta,
            'reserved_after' => $reserved,
        ]);
    }
}
