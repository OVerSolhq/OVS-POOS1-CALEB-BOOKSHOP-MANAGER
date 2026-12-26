<?php

namespace Tests\Feature\Sales;

use App\Livewire\Sales\Index;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Services\InventoryService;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesActors;
use Tests\TestCase;

class SalesScreenTest extends TestCase
{
    use CreatesActors;
    use RefreshDatabase;

    public function test_a_viewer_can_open_the_sales_screen(): void
    {
        $actor = $this->actorWithPermissions(['sales.view']);

        $this->actingAs($actor)
            ->get(route('sales.index'))
            ->assertOk();
    }

    public function test_a_user_without_sales_permissions_is_turned_away(): void
    {
        $actor = $this->actorWithPermissions([]);

        $this->actingAs($actor)
            ->get(route('sales.index'))
            ->assertForbidden();
    }

    public function test_a_cashier_can_book_a_sale(): void
    {
        $actor = $this->actorWithPermissions([
            'sales.view',
            'sales.record_walk_in',
        ]);

        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create([
            'product_id' => $product->id,
            'amount' => 450000,
        ]);

        app(InventoryService::class)->receive($product, $location, 5);

        Livewire::actingAs($actor)
            ->test(Index::class)
            ->call('startRecording')
            ->set('recordLocationId', (string) $location->id)
            ->set('recordCustomer', 'Amaka Obi')
            ->set('basket', [
                ['product_id' => (string) $product->id, 'quantity' => '2'],
            ])
            ->call('recordSale')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sales', [
            'status' => 'completed',
            'customer_name' => 'Amaka Obi',
            'total' => 900000,
        ]);

        $this->assertDatabaseHas('stock_levels', [
            'product_id' => $product->id,
            'on_hand' => 3,
            'reserved' => 0,
        ]);
    }

    public function test_a_viewer_cannot_book_a_sale(): void
    {
        $actor = $this->actorWithPermissions(['sales.view']);

        Livewire::actingAs($actor)
            ->test(Index::class)
            ->call('startRecording')
            ->assertForbidden();
    }

    public function test_a_refunder_can_refund_a_sale(): void
    {
        $actor = $this->actorWithPermissions([
            'sales.view',
            'sales.refund',
        ]);

        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        app(InventoryService::class)->receive($product, $location, 5);

        $sale = app(SalesService::class)->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);

        Livewire::actingAs($actor)
            ->test(Index::class)
            ->call('refund', $sale->id)
            ->assertHasNoErrors();

        $this->assertSame('refunded', $sale->refresh()->status);
    }

    public function test_a_cashier_cannot_refund_a_sale(): void
    {
        $actor = $this->actorWithPermissions([
            'sales.view',
            'sales.record_walk_in',
        ]);

        $product = Product::factory()->create();
        $location = Location::factory()->create();

        ProductPrice::factory()->create(['product_id' => $product->id]);

        app(InventoryService::class)->receive($product, $location, 5);

        $sale = app(SalesService::class)->record($location, [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);

        Livewire::actingAs($actor)
            ->test(Index::class)
            ->call('refund', $sale->id)
            ->assertForbidden();
    }
}
