<?php

namespace Tests\Feature\Sales;

use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\CreatesActors;
use Tests\TestCase;

class SalePolicyTest extends TestCase
{
    use CreatesActors;
    use RefreshDatabase;

    public function test_sales_access_is_split_by_permission(): void
    {
        $viewer = $this->actorWithPermissions(['sales.view']);
        $cashier = $this->actorWithPermissions(['sales.view', 'sales.record_walk_in']);
        $processor = $this->actorWithPermissions(['sales.view', 'orders.process']);
        $refunder = $this->actorWithPermissions(['sales.view', 'sales.refund']);
        $supervisor = $this->actorWithPermissions(['sales.view', 'sales.void']);

        $sale = Sale::factory()->create();

        $this->assertTrue(Gate::forUser($viewer)->allows('viewAny', Sale::class));
        $this->assertFalse(Gate::forUser($viewer)->allows('create', Sale::class));
        $this->assertFalse(Gate::forUser($viewer)->allows('refund', $sale));

        $this->assertTrue(Gate::forUser($cashier)->allows('create', Sale::class));
        $this->assertFalse(Gate::forUser($cashier)->allows('recordOrder', Sale::class));
        $this->assertFalse(Gate::forUser($cashier)->allows('refund', $sale));

        $this->assertTrue(Gate::forUser($processor)->allows('recordOrder', Sale::class));
        $this->assertTrue(Gate::forUser($refunder)->allows('refund', $sale));
        $this->assertTrue(Gate::forUser($supervisor)->allows('voidSale', $sale));
    }

    public function test_sales_are_never_edited_or_deleted(): void
    {
        $cashier = $this->actorWithPermissions(['sales.view', 'sales.record_walk_in']);

        $sale = Sale::factory()->create();

        $this->assertFalse(Gate::forUser($cashier)->allows('update', $sale));
        $this->assertFalse(Gate::forUser($cashier)->allows('delete', $sale));
    }
}
