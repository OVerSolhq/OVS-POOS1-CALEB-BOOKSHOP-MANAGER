<?php

namespace Tests\Feature\Inventory;

use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_receiving_stock_opens_a_record_and_writes_the_ledger(): void
    {
        $service = app(InventoryService::class);
        $product = Product::factory()->create();

        $movement = $service->receive($product, 12);

        $this->assertSame('receipt', $movement->type);
        $this->assertSame(12, $movement->on_hand_delta);
        $this->assertSame(12, $movement->on_hand_after);
        $this->assertSame(0, $movement->reserved_delta);

        $this->assertDatabaseHas('stock_levels', [
            'product_id' => $product->id,
            'on_hand' => 12,
            'reserved' => 0,
        ]);
    }

    public function test_the_ledger_always_agrees_with_the_materialised_balance(): void
    {
        $service = app(InventoryService::class);
        $product = Product::factory()->create();

        $service->receive($product, 10);
        $service->adjust($product, -2);
        $service->adjust($product, 5);

        $this->assertSame(13, $service->onHand($product));
        $this->assertSame(0, $service->reserved($product));
        $this->assertSame(13, $service->available($product));
        $this->assertSame(
            $service->ledgerOnHand($product),
            $service->onHand($product)
        );
        $this->assertSame(
            $service->ledgerReserved($product),
            $service->reserved($product)
        );
        $this->assertSame(
            $service->ledgerAvailable($product),
            $service->available($product)
        );
    }

    public function test_each_movement_records_the_on_hand_after_it(): void
    {
        $service = app(InventoryService::class);
        $product = Product::factory()->create();

        $service->receive($product, 10);
        $service->adjust($product, -4);

        $movements = StockMovement::query()->orderBy('id')->get();

        $this->assertSame(10, $movements[0]->on_hand_after);
        $this->assertSame(6, $movements[1]->on_hand_after);
    }

    public function test_stock_can_never_go_below_zero(): void
    {
        $service = app(InventoryService::class);
        $product = Product::factory()->create();

        $service->receive($product, 3);

        $this->expectException(ValidationException::class);

        $service->adjust($product, -4);
    }

    public function test_a_refused_adjustment_changes_nothing(): void
    {
        $service = app(InventoryService::class);
        $product = Product::factory()->create();

        $service->receive($product, 3);

        try {
            $service->adjust($product, -4);
        } catch (ValidationException) {
            // The refusal is the point of the test.
        }

        $this->assertSame(3, $service->onHand($product));
        $this->assertSame(3, $service->available($product));
        $this->assertSame(1, StockMovement::query()->count());
    }

    public function test_a_receipt_must_add_at_least_one_copy(): void
    {
        $service = app(InventoryService::class);
        $product = Product::factory()->create();

        $this->expectException(ValidationException::class);

        $service->receive($product, 0);
    }

    public function test_a_product_keeps_a_single_balance(): void
    {
        $service = app(InventoryService::class);
        $product = Product::factory()->create();

        $service->receive($product, 5);
        $service->receive($product, 8);

        $this->assertSame(13, $service->onHand($product));
        $this->assertSame(
            1,
            StockLevel::query()->where('product_id', $product->id)->count()
        );
    }

    public function test_receiving_stock_is_audited(): void
    {
        $service = app(InventoryService::class);
        $product = Product::factory()->create();

        $service->receive($product, 7);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'stock.receipt',
            'auditable_type' => Product::class,
            'auditable_id' => $product->id,
        ]);
    }

    public function test_taking_stock_for_a_sale_writes_a_movement(): void
    {
        $service = app(InventoryService::class);
        $product = Product::factory()->create();

        $service->receive($product, 5);
        $movement = $service->deduct($product, 2);

        $this->assertSame('sale', $movement->type);
        $this->assertSame(-2, $movement->on_hand_delta);
        $this->assertSame(3, $movement->on_hand_after);
        $this->assertSame(0, $movement->reserved_delta);
        $this->assertSame(3, $service->onHand($product));
        $this->assertSame(3, $service->available($product));
    }
}
