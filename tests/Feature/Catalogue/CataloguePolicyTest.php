<?php

namespace Tests\Feature\Catalogue;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\CreatesActors;
use Tests\TestCase;

class CataloguePolicyTest extends TestCase
{
    use CreatesActors;
    use RefreshDatabase;

    public function test_a_user_with_products_view_can_browse_the_catalogue(): void
    {
        $actor = $this->actorWithPermissions(['products.view']);

        $this->assertTrue(Gate::forUser($actor)->allows('viewAny', Product::class));
        $this->assertTrue(Gate::forUser($actor)->allows('viewAny', Category::class));
        $this->assertTrue(Gate::forUser($actor)->allows('viewAny', ProductPrice::class));
    }

    public function test_a_user_without_catalogue_permissions_cannot_browse(): void
    {
        $actor = $this->actorWithPermissions([]);

        $this->assertFalse(Gate::forUser($actor)->allows('viewAny', Product::class));
        $this->assertFalse(Gate::forUser($actor)->allows('create', Product::class));
    }

    public function test_only_a_catalogue_manager_can_write_products_and_categories(): void
    {
        $actor = $this->actorWithPermissions([
            'products.view',
            'products.create',
            'products.update',
            'categories.manage',
        ]);

        $product = Product::factory()->create();

        $this->assertTrue(Gate::forUser($actor)->allows('create', Product::class));
        $this->assertTrue(Gate::forUser($actor)->allows('update', $product));
        $this->assertTrue(Gate::forUser($actor)->allows('create', Category::class));
    }

    public function test_prices_are_only_managed_with_the_prices_permission(): void
    {
        $viewer = $this->actorWithPermissions(['products.view']);
        $pricer = $this->actorWithPermissions(['products.view', 'prices.manage']);

        $price = ProductPrice::factory()->create();

        $this->assertFalse(Gate::forUser($viewer)->allows('manage', $price));
        $this->assertFalse(Gate::forUser($viewer)->allows('create', ProductPrice::class));
        $this->assertTrue(Gate::forUser($pricer)->allows('manage', $price));
        $this->assertTrue(Gate::forUser($pricer)->allows('create', ProductPrice::class));
    }

    public function test_price_history_is_never_editable(): void
    {
        $pricer = $this->actorWithPermissions(['products.view', 'prices.manage']);

        $price = ProductPrice::factory()->create();

        $this->assertFalse(Gate::forUser($pricer)->allows('update', $price));
        $this->assertFalse(Gate::forUser($pricer)->allows('delete', $price));
    }
}
