<?php

namespace Tests\Feature\Reservations;

use App\Models\Location;
use App\Models\Product;
use App\Models\Reservation;
use App\Services\InventoryService;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReservationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_holding_copies_sets_them_aside_without_taking_them_off_the_shelf(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 5);

        $reservation = $reservations->reserve($product, $location, 2, 'Amaka Obi');

        $this->assertSame('active', $reservation->status);
        $this->assertSame('Amaka Obi', $reservation->customer_name);

        // The copies are still on the shelf, so the count has not moved.
        $this->assertSame(5, $inventory->onHand($product, $location));

        // They are spoken for, so they cannot be sold to anyone else.
        $this->assertSame(2, $inventory->reserved($product, $location));
        $this->assertSame(3, $inventory->available($product, $location));

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'reservation_hold',
            'on_hand_delta' => 0,
            'on_hand_after' => 5,
            'reserved_delta' => 2,
            'reserved_after' => 2,
        ]);
    }

    public function test_a_hold_cannot_exceed_what_is_available(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 2);

        $this->expectException(ValidationException::class);

        $reservations->reserve($product, $location, 3);
    }

    public function test_a_refused_hold_leaves_the_shelf_untouched(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 2);

        try {
            $reservations->reserve($product, $location, 3);
        } catch (ValidationException) {
            // The refusal is the point of the test.
        }

        $this->assertSame(2, $inventory->onHand($product, $location));
        $this->assertSame(0, $inventory->reserved($product, $location));
        $this->assertSame(2, $inventory->available($product, $location));
        $this->assertSame(0, Reservation::query()->count());
    }

    public function test_releasing_a_hold_puts_the_copies_back_on_the_market(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 5);
        $reservation = $reservations->reserve($product, $location, 2);

        $reservations->release($reservation);

        $this->assertSame('released', $reservation->refresh()->status);
        $this->assertSame(5, $inventory->onHand($product, $location));
        $this->assertSame(0, $inventory->reserved($product, $location));
        $this->assertSame(5, $inventory->available($product, $location));
        $this->assertSame(
            $inventory->ledgerAvailable($product, $location),
            $inventory->available($product, $location)
        );
    }

    public function test_a_hold_cannot_be_released_twice(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 5);
        $reservation = $reservations->reserve($product, $location, 2);

        $reservations->release($reservation);

        $this->expectException(ValidationException::class);

        $reservations->release($reservation->refresh());
    }

    public function test_the_ledger_agrees_with_the_balance_after_a_hold_and_a_release(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 5);
        $reservation = $reservations->reserve($product, $location, 2);
        $reservations->release($reservation);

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

    public function test_holding_is_audited(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 5);
        $reservation = $reservations->reserve($product, $location, 2);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reservation.created',
            'auditable_type' => Reservation::class,
            'auditable_id' => $reservation->id,
        ]);
    }

    public function test_the_expiry_command_releases_holds_that_have_run_out(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 5);

        $expired = $reservations->reserve($product, $location, 2, null, null, now()->subHour());
        $open = $reservations->reserve($product, $location, 1, null, null, now()->addDay());

        $this->artisan('reservations:expire')->assertSuccessful();

        $this->assertSame('expired', $expired->refresh()->status);
        $this->assertSame('active', $open->refresh()->status);
        $this->assertSame(5, $inventory->onHand($product, $location));
        $this->assertSame(1, $inventory->reserved($product, $location));
        $this->assertSame(4, $inventory->available($product, $location));
    }
}
