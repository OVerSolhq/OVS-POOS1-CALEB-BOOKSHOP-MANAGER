<?php

namespace Tests\Feature\Catalogue;

use App\Livewire\Catalogue\Categories;
use App\Livewire\Catalogue\Products;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesActors;
use Tests\TestCase;

class CatalogueScreenTest extends TestCase
{
    use CreatesActors;
    use RefreshDatabase;

    public function test_a_viewer_can_open_the_product_catalogue(): void
    {
        $actor = $this->actorWithPermissions(['products.view']);

        $this->actingAs($actor)
            ->get(route('catalogue.products.index'))
            ->assertOk();
    }

    public function test_a_viewer_can_open_the_category_catalogue(): void
    {
        $actor = $this->actorWithPermissions(['products.view']);

        $this->actingAs($actor)
            ->get(route('catalogue.categories.index'))
            ->assertOk();
    }

    public function test_a_user_without_catalogue_permissions_is_turned_away(): void
    {
        $actor = $this->actorWithPermissions([]);

        $this->actingAs($actor)
            ->get(route('catalogue.products.index'))
            ->assertForbidden();

        $this->actingAs($actor)
            ->get(route('catalogue.categories.index'))
            ->assertForbidden();
    }

    public function test_a_catalogue_manager_can_add_a_product(): void
    {
        $actor = $this->actorWithPermissions([
            'products.view',
            'products.create',
        ]);

        Livewire::actingAs($actor)
            ->test(Products::class)
            ->set('sku', 'bk-1042')
            ->set('name', 'The House at Riverton')
            ->call('createProduct')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'sku' => 'BK-1042',
            'name' => 'The House at Riverton',
        ]);
    }

    public function test_a_catalogue_manager_can_add_a_category(): void
    {
        $actor = $this->actorWithPermissions([
            'products.view',
            'categories.manage',
        ]);

        Livewire::actingAs($actor)
            ->test(Categories::class)
            ->set('name', 'Literature')
            ->call('createCategory')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Literature',
            'slug' => 'literature',
        ]);
    }

    public function test_a_pricer_can_record_a_price(): void
    {
        $actor = $this->actorWithPermissions([
            'products.view',
            'prices.manage',
        ]);

        $product = Product::factory()->create();

        Livewire::actingAs($actor)
            ->test(Products::class)
            ->call('startPricing', $product->id)
            ->set('priceAmount', '1500.50')
            ->set('priceEffectiveFrom', now()->toDateString())
            ->call('setPrice')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('product_prices', [
            'product_id' => $product->id,
            'amount' => 150050,
            'currency' => 'NGN',
        ]);
    }

    public function test_a_viewer_cannot_record_a_price(): void
    {
        $actor = $this->actorWithPermissions(['products.view']);

        $product = Product::factory()->create();

        Livewire::actingAs($actor)
            ->test(Products::class)
            ->call('startPricing', $product->id)
            ->assertForbidden();
    }

    public function test_a_viewer_cannot_add_a_product(): void
    {
        $actor = $this->actorWithPermissions(['products.view']);

        Livewire::actingAs($actor)
            ->test(Products::class)
            ->call('createProduct')
            ->assertForbidden();
    }

    public function test_a_product_can_be_archived_from_the_catalogue(): void
    {
        $actor = $this->actorWithPermissions([
            'products.view',
            'products.archive',
        ]);

        $product = Product::factory()->create();

        Livewire::actingAs($actor)
            ->test(Products::class)
            ->call('archiveProduct', $product->id)
            ->assertHasNoErrors();

        $this->assertSame('archived', $product->refresh()->status);
    }

    public function test_a_category_holding_products_is_not_removed(): void
    {
        $actor = $this->actorWithPermissions([
            'products.view',
            'categories.manage',
        ]);

        $product = Product::factory()->create();

        Livewire::actingAs($actor)
            ->test(Categories::class)
            ->call('deleteCategory', (int) $product->category_id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', ['id' => $product->category_id]);
    }
}
