<?php

namespace Tests\Feature\Inventory;

use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\CreatesActors;
use Tests\TestCase;

class InventoryPolicyTest extends TestCase
{
    use CreatesActors;
    use RefreshDatabase;

    public function test_inventory_access_is_split_by_permission(): void
    {
        $viewer = $this->actorWithPermissions(['inventory.view']);
        $receiver = $this->actorWithPermissions(['inventory.view', 'inventory.receive']);
        $adjuster = $this->actorWithPermissions(['inventory.view', 'inventory.adjust']);
        $auditor = $this->actorWithPermissions(['inventory.view', 'inventory.view_movements']);

        $this->assertTrue(Gate::forUser($viewer)->allows('viewAny', StockMovement::class));
        $this->assertFalse(Gate::forUser($viewer)->allows('receive', StockMovement::class));
        $this->assertFalse(Gate::forUser($viewer)->allows('adjust', StockMovement::class));
        $this->assertFalse(Gate::forUser($viewer)->allows('viewMovements', StockMovement::class));

        $this->assertTrue(Gate::forUser($receiver)->allows('receive', StockMovement::class));
        $this->assertFalse(Gate::forUser($receiver)->allows('adjust', StockMovement::class));

        $this->assertTrue(Gate::forUser($adjuster)->allows('adjust', StockMovement::class));

        $this->assertTrue(Gate::forUser($auditor)->allows('viewMovements', StockMovement::class));
    }

    public function test_movements_are_never_written_by_hand(): void
    {
        $actor = $this->actorWithPermissions(['inventory.view', 'inventory.receive', 'inventory.adjust']);

        $movement = StockMovement::factory()->create();

        $this->assertFalse(Gate::forUser($actor)->allows('create', StockMovement::class));
        $this->assertFalse(Gate::forUser($actor)->allows('update', $movement));
        $this->assertFalse(Gate::forUser($actor)->allows('delete', $movement));
    }
}
