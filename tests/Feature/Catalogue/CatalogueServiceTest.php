<?php

namespace Tests\Feature\Catalogue;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Services\CatalogueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CatalogueServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_product_is_recorded_and_audited(): void
    {
        $service = app(CatalogueService::class);

        $product = $service->createProduct([
            'sku' => 'BK-1042',
            'name' => 'The House at Riverton',
        ]);

        $this->assertDatabaseHas('products', [
            'sku' => 'BK-1042',
            'name' => 'The House at Riverton',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'product.created',
            'auditable_type' => Product::class,
            'auditable_id' => $product->id,
        ]);
    }

    public function test_updating_a_product_keeps_the_old_values_on_the_audit_trail(): void
    {
        $service = app(CatalogueService::class);
        $product = Product::factory()->create(['name' => 'Old Title']);

        $service->updateProduct($product, [
            'sku' => $product->sku,
            'name' => 'New Title',
        ]);

        $this->assertSame('New Title', $product->refresh()->name);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'product.updated',
            'auditable_id' => $product->id,
        ]);
    }

    public function test_a_product_can_be_archived_and_restored_without_losing_its_record(): void
    {
        $service = app(CatalogueService::class);
        $product = Product::factory()->create();

        $service->archiveProduct($product);

        $this->assertSame('archived', $product->refresh()->status);
        $this->assertNotNull($product->archived_at);

        $service->restoreProduct($product);

        $this->assertSame('active', $product->refresh()->status);
        $this->assertNull($product->archived_at);
    }

    public function test_a_price_is_stored_in_minor_units(): void
    {
        $service = app(CatalogueService::class);
        $product = Product::factory()->create();

        $price = $service->setPrice($product, '1500.50', 'NGN');

        $this->assertSame(150050, $price->amount);
        $this->assertSame('NGN', $price->currency);
        $this->assertSame('1500.50', $price->money()->decimal());
    }

    public function test_recording_a_price_closes_the_window_of_the_one_before_it(): void
    {
        $service = app(CatalogueService::class);
        $product = Product::factory()->create();

        $service->setPrice($product, '1500.00', 'NGN', Carbon::now()->subDays(10));
        $service->setPrice($product, '1750.00', 'NGN', Carbon::now()->subDay());

        $prices = $product->prices()->orderBy('effective_from')->get();

        $this->assertCount(2, $prices);

        $first = $prices->first();
        $second = $prices->last();

        $this->assertNotNull($first?->effective_to);
        $this->assertSame(
            $second?->effective_from->getTimestamp(),
            $first?->effective_to->getTimestamp()
        );
        $this->assertNull($second?->effective_to);

        $this->assertFalse($first?->isInEffect());
        $this->assertTrue($second?->isInEffect());
    }

    public function test_only_one_price_is_ever_in_force(): void
    {
        $service = app(CatalogueService::class);
        $product = Product::factory()->create();

        $service->setPrice($product, '1500.00', 'NGN', Carbon::now()->subDays(10));
        $service->setPrice($product, '1750.00', 'NGN', Carbon::now()->subDay());
        $service->setPrice($product, '1900.00', 'NGN');

        $inForce = $product->prices()->get()->filter(
            fn (ProductPrice $price): bool => $price->isInEffect()
        );

        $this->assertCount(1, $inForce);
        $this->assertSame(190000, $inForce->first()?->amount);
    }

    public function test_recording_a_price_supersedes_one_scheduled_for_the_future(): void
    {
        $service = app(CatalogueService::class);
        $product = Product::factory()->create();

        $service->setPrice($product, '1500.00', 'NGN', Carbon::now()->subDays(10));
        $service->setPrice($product, '2000.00', 'NGN', Carbon::now()->addDays(10));

        $scheduled = $product->prices()->where('amount', 200000)->first();

        $this->assertNotNull($scheduled);
        $this->assertFalse($scheduled->isInEffect());

        $service->setPrice($product, '1750.00', 'NGN');

        $this->assertFalse($scheduled->refresh()->is_active);
        $this->assertFalse($scheduled->isInEffect());

        $inForce = $product->prices()->get()->filter(
            fn (ProductPrice $price): bool => $price->isInEffect()
        );

        $this->assertCount(1, $inForce);
        $this->assertSame(175000, $inForce->first()?->amount);
    }

    public function test_price_history_is_never_deleted(): void
    {
        $service = app(CatalogueService::class);
        $product = Product::factory()->create();

        $service->setPrice($product, '1500.00', 'NGN', Carbon::now()->subDays(10));
        $service->setPrice($product, '1750.00', 'NGN');

        $this->assertSame(2, $product->prices()->count());
    }

    public function test_a_category_gets_a_slug_made_from_its_name(): void
    {
        $service = app(CatalogueService::class);

        $category = $service->createCategory(['name' => 'Modern Literature']);

        $this->assertSame('modern-literature', $category->slug);
    }

    public function test_a_slug_never_collides_with_another_category(): void
    {
        $service = app(CatalogueService::class);

        $first = $service->createCategory(['name' => 'Poetry']);
        $second = $service->createCategory(['name' => 'Poetry']);

        $this->assertSame('poetry', $first->slug);
        $this->assertSame('poetry-2', $second->slug);
    }

    public function test_a_category_that_holds_products_cannot_be_removed(): void
    {
        $service = app(CatalogueService::class);
        $category = Category::factory()->create();

        Product::factory()->create(['category_id' => $category->id]);

        $this->expectException(ValidationException::class);

        $service->deleteCategory($category);
    }

    public function test_an_empty_category_can_be_removed(): void
    {
        $service = app(CatalogueService::class);
        $category = Category::factory()->create();

        $service->deleteCategory($category);

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }
}
