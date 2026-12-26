<?php

namespace App\Livewire\Inventory;

use App\Models\Location;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Stock Ledger')]
class Movements extends Component
{
    use WithPagination;

    public string $search = '';

    public string $typeFilter = '';

    public string $locationFilter = '';

    public function mount(): void
    {
        Gate::authorize('viewMovements', StockMovement::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedLocationFilter(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, StockMovement>
     */
    #[Computed]
    public function movements()
    {
        return StockMovement::query()
            ->with(['product', 'location', 'user'])
            ->when($this->search, function ($query) {
                $query->whereHas('product', function ($q) {
                    $q->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('sku', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->typeFilter !== '', function ($query) {
                $query->where('type', $this->typeFilter);
            })
            ->when($this->locationFilter !== '', function ($query) {
                $query->where('location_id', $this->locationFilter);
            })
            ->latest('id')
            ->paginate(20);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'movements' => StockMovement::query()->count(),
            'received' => (int) StockMovement::query()->where('on_hand_delta', '>', 0)->sum('on_hand_delta'),
            'removed' => abs((int) StockMovement::query()->where('on_hand_delta', '<', 0)->sum('on_hand_delta')),
            'set_aside' => (int) StockMovement::query()->where('reserved_delta', '>', 0)->sum('reserved_delta'),
            'today' => StockMovement::query()->whereDate('created_at', today())->count(),
        ];
    }

    /**
     * @return Collection<int, Location>
     */
    #[Computed]
    public function locations()
    {
        return Location::query()
            ->orderBy('name')
            ->get();
    }
}
