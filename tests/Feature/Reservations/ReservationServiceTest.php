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

    public function test_holding_copies_takes_them_off_the_shelf(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 5);

        $reservation = $reservations->reserve($product, $location, 2, 'Amaka Obi');

        $this->assertSame('active', $reservation->status);
        $this->assertSame('Amaka Obi', $reservation->customer_name);
        $this->assertSame(3, $inventory->balance($product, $location));

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'reservation_hold',
            'quantity' => -2,
            'balance_after' => 3,
        ]);
    }

    public function test_a_hold_cannot_exceed_what_is_on_the_shelf(): void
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

        $this->assertSame(2, $inventory->balance($product, $location));
        $this->assertSame(0, Reservation::query()->count());
    }

    public function test_releasing_a_hold_puts_the_copies_back(): void
    {
        $inventory = app(InventoryService::class);
        $reservations = app(ReservationService::class);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $inventory->receive($product, $location, 5);
        $reservation = $reservations->reserve($product, $location, 2);

        $reservations->release($reservation);

        $this->assertSame('released', $reservation->refresh()->status);
        $this->assertSame(5, $inventory->balance($product, $location));
        $this->assertSame(
            $inventory->ledgerBalance($product, $location),
            $inventory->balance($product, $location)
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
            $inventory->ledgerBalance($product, $location),
            $inventory->balance($product, $location)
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
        $this->assertSame(4, $inventory->balance($product, $location));
    }
}
