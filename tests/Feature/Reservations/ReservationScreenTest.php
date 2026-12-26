<?php

namespace Tests\Feature\Reservations;

use App\Livewire\Reservations\Index;
use App\Models\Location;
use App\Models\Product;
use App\Services\InventoryService;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesActors;
use Tests\TestCase;

class ReservationScreenTest extends TestCase
{
    use CreatesActors;
    use RefreshDatabase;

    public function test_a_viewer_can_open_the_reservations_screen(): void
    {
        $actor = $this->actorWithPermissions(['reservations.view']);

        $this->actingAs($actor)
            ->get(route('reservations.index'))
            ->assertOk();
    }

    public function test_a_user_without_reservations_permissions_is_turned_away(): void
    {
        $actor = $this->actorWithPermissions([]);

        $this->actingAs($actor)
            ->get(route('reservations.index'))
            ->assertForbidden();
    }

    public function test_a_customer_can_hold_copies(): void
    {
        $actor = $this->actorWithPermissions([
            'reservations.view',
            'reservations.create',
        ]);

        $product = Product::factory()->create();
        $location = Location::factory()->create();

        app(InventoryService::class)->receive($product, $location, 5);

        Livewire::actingAs($actor)
            ->test(Index::class)
            ->set('reserveProductId', (string) $product->id)
            ->set('reserveLocationId', (string) $location->id)
            ->set('reserveQuantity', '2')
            ->set('reserveCustomer', 'Amaka Obi')
            ->call('reserve')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('reservations', [
            'product_id' => $product->id,
            'location_id' => $location->id,
            'quantity' => 2,
            'customer_name' => 'Amaka Obi',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('stock_levels', [
            'product_id' => $product->id,
            'on_hand' => 5,
            'reserved' => 2,
        ]);
    }

    public function test_a_viewer_cannot_hold_copies(): void
    {
        $actor = $this->actorWithPermissions(['reservations.view']);

        Livewire::actingAs($actor)
            ->test(Index::class)
            ->call('reserve')
            ->assertForbidden();
    }

    public function test_a_releaser_can_release_a_hold(): void
    {
        $actor = $this->actorWithPermissions([
            'reservations.view',
            'reservations.release',
        ]);

        $product = Product::factory()->create();
        $location = Location::factory()->create();

        app(InventoryService::class)->receive($product, $location, 3);

        $reservation = app(ReservationService::class)->reserve(
            $product,
            $location,
            1,
        );

        Livewire::actingAs($actor)
            ->test(Index::class)
            ->call('release', $reservation->id)
            ->assertHasNoErrors();

        $this->assertSame('released', $reservation->refresh()->status);
    }

    public function test_a_holder_cannot_release_a_hold(): void
    {
        $actor = $this->actorWithPermissions([
            'reservations.view',
            'reservations.create',
        ]);

        $product = Product::factory()->create();
        $location = Location::factory()->create();

        app(InventoryService::class)->receive($product, $location, 3);

        $reservation = app(ReservationService::class)->reserve(
            $product,
            $location,
            1,
        );

        Livewire::actingAs($actor)
            ->test(Index::class)
            ->call('release', $reservation->id)
            ->assertForbidden();
    }
}
