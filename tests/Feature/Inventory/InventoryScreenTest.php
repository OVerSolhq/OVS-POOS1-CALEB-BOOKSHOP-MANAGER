<?php

namespace Tests\Feature\Inventory;

use App\Livewire\Inventory\Movements;
use App\Livewire\Inventory\Stock;
use App\Models\Location;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesActors;
use Tests\TestCase;

class InventoryScreenTest extends TestCase
{
    use CreatesActors;
    use RefreshDatabase;

    public function test_a_viewer_can_open_the_stock_screen(): void
    {
        $actor = $this->actorWithPermissions(['inventory.view']);

        $this->actingAs($actor)
            ->get(route('inventory.stock.index'))
            ->assertOk();
    }

    public function test_a_user_without_inventory_permissions_is_turned_away(): void
    {
        $actor = $this->actorWithPermissions([]);

        $this->actingAs($actor)
            ->get(route('inventory.stock.index'))
            ->assertForbidden();

        $this->actingAs($actor)
            ->get(route('inventory.movements.index'))
            ->assertForbidden();
    }

    public function test_the_ledger_needs_the_movements_permission(): void
    {
        $viewer = $this->actorWithPermissions(['inventory.view']);
        $ledger = $this->actorWithPermissions(['inventory.view', 'inventory.view_movements']);

        $this->actingAs($viewer)
            ->get(route('inventory.movements.index'))
            ->assertForbidden();

        $this->actingAs($ledger)
            ->get(route('inventory.movements.index'))
            ->assertOk();
    }

    public function test_a_receiver_can_take_stock_in(): void
    {
        $actor = $this->actorWithPermissions([
            'inventory.view',
            'inventory.receive',
        ]);

        $product = Product::factory()->create();
        $location = Location::factory()->create();

        Livewire::actingAs($actor)
            ->test(Stock::class)
            ->set('receiveProductId', (string) $product->id)
            ->set('receiveLocationId', (string) $location->id)
            ->set('receiveQuantity', '12')
            ->call('receiveStock')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('stock_levels', [
            'product_id' => $product->id,
            'location_id' => $location->id,
            'on_hand' => 12,
            'reserved' => 0,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'receipt',
            'on_hand_delta' => 12,
            'on_hand_after' => 12,
        ]);
    }

    public function test_a_viewer_cannot_take_stock_in(): void
    {
        $actor = $this->actorWithPermissions(['inventory.view']);

        Livewire::actingAs($actor)
            ->test(Stock::class)
            ->call('receiveStock')
            ->assertForbidden();
    }

    public function test_an_adjuster_can_correct_the_count(): void
    {
        $actor = $this->actorWithPermissions([
            'inventory.view',
            'inventory.receive',
            'inventory.adjust',
        ]);

        $product = Product::factory()->create();
        $location = Location::factory()->create();

        Livewire::actingAs($actor)
            ->test(Stock::class)
            ->set('receiveProductId', (string) $product->id)
            ->set('receiveLocationId', (string) $location->id)
            ->set('receiveQuantity', '5')
            ->call('receiveStock')
            ->set('adjustProductId', (string) $product->id)
            ->set('adjustLocationId', (string) $location->id)
            ->set('adjustQuantity', '-3')
            ->call('adjustStock')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('stock_levels', [
            'product_id' => $product->id,
            'on_hand' => 2,
        ]);
    }

    public function test_a_receiver_cannot_adjust_the_count(): void
    {
        $actor = $this->actorWithPermissions([
            'inventory.view',
            'inventory.receive',
        ]);

        Livewire::actingAs($actor)
            ->test(Stock::class)
            ->call('adjustStock')
            ->assertForbidden();
    }

    public function test_the_ledger_screen_lists_what_happened(): void
    {
        $actor = $this->actorWithPermissions(['inventory.view', 'inventory.view_movements']);
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        app(InventoryService::class)->receive($product, $location, 5);

        Livewire::actingAs($actor)
            ->test(Movements::class)
            ->assertSee($product->name)
            ->assertSee('Receipt');
    }

    public function test_the_stock_screen_shows_the_balance(): void
    {
        $actor = $this->actorWithPermissions(['inventory.view', 'inventory.receive']);
        $product = Product::factory()->create(['name' => 'Things Fall Apart']);
        $location = Location::factory()->create(['name' => 'Main Store']);

        Livewire::actingAs($actor)
            ->test(Stock::class)
            ->call('startReceive', $product->id, $location->id)
            ->set('receiveQuantity', '4')
            ->call('receiveStock')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('stock_levels', [
            'product_id' => $product->id,
            'location_id' => $location->id,
            'on_hand' => 4,
        ]);
    }
}
