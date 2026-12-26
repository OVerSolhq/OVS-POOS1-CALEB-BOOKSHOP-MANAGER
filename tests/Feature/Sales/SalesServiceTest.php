<?php

namespace Tests\Feature\Sales;

use App\Models\Location;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Services\ReservationService;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_recording_a_sale_takes_the_copies_off_the_shelf(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create([
            'product_id' => $product->id,
            'amount' => 450000,
        ]);

        $inventory->receive($product, $location, 5);

        $sale = $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ], 'walk_in', 'Amaka Obi');

        $this->assertSame('completed', $sale->status);
        $this->assertSame('walk_in', $sale->channel);
        $this->assertSame('Amaka Obi', $sale->customer_name);
        $this->assertSame(3, $inventory->onHand($product, $location));
        $this->assertSame(3, $inventory->available($product, $location));

        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 450000,
            'line_total' => 900000,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'sale',
            'on_hand_delta' => -2,
            'on_hand_after' => 3,
            'reserved_delta' => 0,
        ]);
    }

    public function test_the_totals_are_added_up_in_minor_units(): void
    {
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create([
            'product_id' => $product->id,
            'amount' => 450000,
        ]);

        app(InventoryService::class)->receive($product, $location, 5);

        $sale = $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ], 'walk_in', null, null, null, 50000, 25000);

        $this->assertSame(900000, $sale->subtotal);
        $this->assertSame(50000, $sale->discount);
        $this->assertSame(25000, $sale->tax);
        $this->assertSame(875000, $sale->total);
    }

    public function test_a_sale_cannot_exceed_what_is_available(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        $inventory->receive($product, $location, 2);

        try {
            $sales->record($location, [
                ['product_id' => $product->id, 'quantity' => 3],
            ]);

            $this->fail('The sale should have been refused.');
        } catch (ValidationException) {
            // The refusal is the point of the test.
        }

        $this->assertSame(2, $inventory->available($product, $location));
        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(0, StockMovement::query()->where('type', 'sale')->count());
    }

    public function test_a_title_without_a_price_in_force_cannot_be_sold(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 5);

        try {
            $sales->record($location, [
                ['product_id' => $product->id, 'quantity' => 1],
            ]);

            $this->fail('The sale should have been refused.');
        } catch (ValidationException) {
            // The refusal is the point of the test.
        }

        $this->assertSame(5, $inventory->available($product, $location));
        $this->assertSame(0, Sale::query()->count());
    }

    public function test_the_same_key_books_the_sale_only_once(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        $inventory->receive($product, $location, 5);

        $lines = [['product_id' => $product->id, 'quantity' => 2]];

        $first = $sales->record($location, $lines, 'walk_in', null, null, 'counter-1');
        $second = $sales->record($location, $lines, 'walk_in', null, null, 'counter-1');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(3, $inventory->available($product, $location));
        $this->assertSame(1, StockMovement::query()->where('type', 'sale')->count());
    }

    public function test_refunding_a_sale_puts_the_copies_back(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        $inventory->receive($product, $location, 5);

        $sale = $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);

        $sales->refund($sale, 'The customer changed their mind.');

        $this->assertSame('refunded', $sale->refresh()->status);
        $this->assertSame(5, $inventory->onHand($product, $location));
        $this->assertSame(5, $inventory->available($product, $location));

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'sale_return',
            'on_hand_delta' => 2,
            'on_hand_after' => 5,
        ]);
    }

    public function test_voiding_a_sale_puts_the_copies_back(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        $inventory->receive($product, $location, 5);

        $sale = $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);

        $sales->voidSale($sale, 'Entered by mistake.');

        $this->assertSame('voided', $sale->refresh()->status);
        $this->assertNotNull($sale->refresh()->voided_at);
        $this->assertSame(5, $inventory->available($product, $location));
    }

    public function test_a_sale_cannot_be_refunded_twice(): void
    {
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        app(InventoryService::class)->receive($product, $location, 5);

        $sale = $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);

        $sales->refund($sale);

        $this->expectException(ValidationException::class);

        $sales->refund($sale->refresh());
    }

    public function test_a_sale_against_a_hold_moves_the_copies_once(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        $inventory->receive($product, $location, 5);

        $reservation = $reservations->reserve($product, $location, 2);

        $sale = $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ], 'walk_in', null, null, null, 0, 0, null, $reservation);

        $this->assertSame('fulfilled', $reservation->refresh()->status);
        $this->assertSame($sale->id, $reservation->refresh()->sale_id);

        // The copies leave the shelf once, and the hold is closed with them.
        $this->assertSame(3, $inventory->onHand($product, $location));
        $this->assertSame(0, $inventory->reserved($product, $location));
        $this->assertSame(3, $inventory->available($product, $location));

        $this->assertSame(1, StockMovement::query()->where('type', 'sale')->count());
        $this->assertSame(1, StockMovement::query()->where('type', 'reservation_hold')->count());

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'sale',
            'on_hand_delta' => -2,
            'reserved_delta' => -2,
        ]);

        $this->assertSame(
            $inventory->ledgerAvailable($product, $location),
            $inventory->available($product, $location)
        );
    }

    public function test_a_hold_may_only_be_sold_on_for_the_copies_it_is_holding(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        $inventory->receive($product, $location, 5);

        $reservation = $reservations->reserve($product, $location, 2);

        $this->expectException(ValidationException::class);

        $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 1],
        ], 'walk_in', null, null, null, 0, 0, null, $reservation);
    }

    public function test_the_ledger_agrees_with_the_balance_after_a_sale(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        $inventory->receive($product, $location, 5);

        $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);

        $this->assertSame(
            $inventory->ledgerOnHand($product, $location),
            $inventory->onHand($product, $location)
        );
        $this->assertSame(
            $inventory->ledgerAvailable($product, $location),
            $inventory->available($product, $location)
        );
    }

    public function test_recording_a_sale_is_audited(): void
    {
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        app(InventoryService::class)->receive($product, $location, 5);

        $sale = $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sale.recorded',
            'auditable_type' => Sale::class,
            'auditable_id' => $sale->id,
        ]);
    }

    public function test_a_reserved_title_is_not_left_behind_when_the_sale_is_refunded(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $sales = app(SalesService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        $inventory->receive($product, $location, 5);

        $reservation = $reservations->reserve($product, $location, 2);

        $sale = $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ], 'walk_in', null, null, null, 0, 0, null, $reservation);

        $sales->refund($sale);

        $this->assertSame(5, $inventory->onHand($product, $location));
        $this->assertSame(0, $inventory->reserved($product, $location));
        $this->assertSame(5, $inventory->available($product, $location));
        $this->assertSame('refunded', $reservation->refresh()->status);
        $this->assertSame(
            $inventory->ledgerAvailable($product, $location),
            $inventory->available($product, $location)
        );
    }
}
