<?php

namespace Tests\Feature\Integrity;

use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Services\ReservationService;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The rules the shelf must never break.
 *
 * A copy can only be sold once, a sale either happens in full or not at all,
 * the ledger must always agree with the count on the shelf, and a hold must
 * never move the count the manager can see.
 */
class InventoryIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_multi_line_sale_rolls_back_whole_when_one_line_cannot_be_sold(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $location = Location::factory()->create();

        $ready = $this->pricedProduct();
        $empty = $this->pricedProduct();

        $inventory->receive($ready, $location, 5);

        try {
            $sales->record($location, [
                ['product_id' => $ready->id, 'quantity' => 2],
                ['product_id' => $empty->id, 'quantity' => 1],
            ]);

            $this->fail('The sale should have been refused.');
        } catch (ValidationException) {
            // The refusal is the point of the test.
        }

        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(5, $inventory->onHand($ready, $location));
        $this->assertSame(5, $inventory->available($ready, $location));
        $this->assertSame(0, StockMovement::query()->where('type', 'sale')->count());
        $this->assertSame(1, StockMovement::query()->where('type', 'receipt')->count());
        $this->assertSame(
            $inventory->ledgerOnHand($ready, $location),
            $inventory->onHand($ready, $location)
        );
        $this->assertSame(
            $inventory->ledgerAvailable($ready, $location),
            $inventory->available($ready, $location)
        );
    }

    public function test_only_one_attempt_to_buy_the_last_copy_succeeds(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $product = $this->pricedProduct();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 1);

        $succeeded = 0;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                $sales->record($location, [
                    ['product_id' => $product->id, 'quantity' => 1],
                ]);

                $succeeded++;
            } catch (ValidationException) {
                // Every attempt after the first must be refused.
            }
        }

        $this->assertSame(1, $succeeded);
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(0, $inventory->onHand($product, $location));
        $this->assertSame(0, $inventory->available($product, $location));
        $this->assertSame(
            $inventory->ledgerOnHand($product, $location),
            $inventory->onHand($product, $location)
        );
        $this->assertSame(
            $inventory->ledgerAvailable($product, $location),
            $inventory->available($product, $location)
        );
    }

    public function test_a_held_copy_cannot_be_sold_as_well(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $sales = app(SalesService::class);
        $product = $this->pricedProduct();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 1);

        $held = false;

        try {
            $reservations->reserve($product, $location, 1);
            $held = true;
        } catch (ValidationException) {
            // The hold should have succeeded.
        }

        $sold = false;

        try {
            $sales->record($location, [
                ['product_id' => $product->id, 'quantity' => 1],
            ]);

            $sold = true;
        } catch (ValidationException) {
            // The sale should have been refused.
        }

        $this->assertTrue($held);
        $this->assertFalse($sold, 'A copy that is being held cannot be sold.');
        $this->assertSame(1, Reservation::query()->count());
        $this->assertSame(0, Sale::query()->count());

        // The copy is still on the shelf, but it is spoken for.
        $this->assertSame(1, $inventory->onHand($product, $location));
        $this->assertSame(1, $inventory->reserved($product, $location));
        $this->assertSame(0, $inventory->available($product, $location));
        $this->assertSame(
            $inventory->ledgerAvailable($product, $location),
            $inventory->available($product, $location)
        );
    }

    public function test_a_hold_never_changes_what_the_manager_can_count(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = $this->pricedProduct();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 10);

        $reservations->reserve($product, $location, 3);

        // A physical count of the shelf still finds ten copies.
        $this->assertSame(10, $inventory->onHand($product, $location));

        // They are spoken for, so only seven can still be sold.
        $this->assertSame(3, $inventory->reserved($product, $location));
        $this->assertSame(7, $inventory->available($product, $location));
    }

    public function test_repeated_submission_with_the_same_key_books_the_sale_once(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $product = $this->pricedProduct();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 5);

        $ids = [];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $sale = $sales->record($location, [
                ['product_id' => $product->id, 'quantity' => 1],
            ], 'walk_in', null, null, 'the-same-key');

            $ids[] = $sale->id;
        }

        $this->assertCount(1, array_unique($ids));
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(1, StockMovement::query()->where('type', 'sale')->count());
        $this->assertSame(4, $inventory->onHand($product, $location));
        $this->assertSame(4, $inventory->available($product, $location));
    }

    public function test_the_balance_after_chain_matches_the_balance(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $reservations = app(ReservationService::class);
        $product = $this->pricedProduct();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 10);

        $sale = $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 3],
        ]);

        $reservation = $reservations->reserve($product, $location, 2);
        $reservations->release($reservation);

        $sales->refund($sale);

        $onHand = 0;
        $reserved = 0;

        foreach (StockMovement::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->orderBy('id')
            ->get() as $movement
        ) {
            $onHand += $movement->on_hand_delta;
            $reserved += $movement->reserved_delta;

            $this->assertSame($onHand, $movement->on_hand_after);
            $this->assertSame($reserved, $movement->reserved_after);
        }

        $this->assertSame($onHand, $inventory->onHand($product, $location));
        $this->assertSame($reserved, $inventory->reserved($product, $location));
        $this->assertSame(10, $onHand);
        $this->assertSame(0, $reserved);
    }

    public function test_the_balance_never_goes_negative_under_a_storm_of_operations(): void
    {
        mt_srand(20261224);

        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $reservations = app(ReservationService::class);
        $location = Location::factory()->create();
        $products = [];

        for ($title = 0; $title < 3; $title++) {
            $product = $this->pricedProduct();
            $products[] = $product;

            $inventory->receive($product, $location, 10);
        }

        for ($step = 0; $step < 60; $step++) {
            $product = $products[mt_rand(0, 2)];
            $choice = mt_rand(0, 5);

            try {
                if ($choice === 0) {
                    $inventory->receive($product, $location, mt_rand(1, 3));
                } elseif ($choice === 1) {
                    $inventory->adjust($product, $location, mt_rand(1, 2));
                } elseif ($choice === 2) {
                    $sales->record($location, [
                        ['product_id' => $product->id, 'quantity' => mt_rand(1, 2)],
                    ]);
                } elseif ($choice === 3) {
                    $reservations->reserve($product, $location, mt_rand(1, 2));
                } elseif ($choice === 4) {
                    $inventory->adjust($product, $location, -mt_rand(1, 2));
                } else {
                    $inventory->receive($product, $location, mt_rand(1, 5));
                }
            } catch (ValidationException) {
                // A refused operation must leave everything exactly as it was.
            }

            $this->assertGreaterThanOrEqual(0, $inventory->onHand($product, $location));
            $this->assertGreaterThanOrEqual(0, $inventory->reserved($product, $location));
            $this->assertGreaterThanOrEqual(0, $inventory->available($product, $location));
            $this->assertSame(
                $inventory->ledgerOnHand($product, $location),
                $inventory->onHand($product, $location)
            );
            $this->assertSame(
                $inventory->ledgerReserved($product, $location),
                $inventory->reserved($product, $location)
            );
            $this->assertSame(
                $inventory->ledgerAvailable($product, $location),
                $inventory->available($product, $location)
            );
        }
    }

    public function test_the_stock_rows_are_locked_in_one_fixed_order(): void
    {
        $queries = [];

        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $location = Location::factory()->create();
        $first = $this->pricedProduct();
        $second = $this->pricedProduct();

        $inventory->receive($first, $location, 5);
        $inventory->receive($second, $location, 5);

        // The lines are given out of order on purpose.
        $sales->record($location, [
            ['product_id' => $second->id, 'quantity' => 1],
            ['product_id' => $first->id, 'quantity' => 1],
        ]);

        $locking = array_values(array_filter($queries, function (string $sql): bool {
            return str_contains($sql, '"stock_levels"') && str_contains(strtolower($sql), 'order by');
        }));

        $this->assertNotEmpty($locking, 'The stock rows should be taken in one ordered query.');
        $this->assertStringContainsString('order by "product_id" asc', $locking[0]);
    }

    public function test_every_movement_is_written_to_the_audit_trail(): void
    {
        $inventory = app(InventoryService::class);
        $sales = app(SalesService::class);
        $product = $this->pricedProduct();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 10);

        $sale = $sales->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);

        $sales->refund($sale);

        $movements = StockMovement::query()->count();
        $audited = AuditLog::query()->where('action', 'like', 'stock.%')->count();

        $this->assertSame($movements, $audited);
    }

    /**
     * A title with a price in force, ready to be sold.
     */
    protected function pricedProduct(): Product
    {
        $product = Product::factory()->create();

        ProductPrice::factory()->create([
            'product_id' => $product->id,
            'amount' => 450000,
        ]);

        return $product;
    }
}
