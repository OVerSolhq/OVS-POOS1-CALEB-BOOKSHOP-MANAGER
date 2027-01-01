<?php

namespace App\Livewire\Inventory;

use App\Models\StockMovement;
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

    /**
     * @return LengthAwarePaginator<int, StockMovement>
     */
    #[Computed]
    public function movements()
    {
        return StockMovement::query()
            ->with(['product', 'user'])
            ->when($this->search, function ($query) {
                $query->whereHas('product', function ($q) {
                    $q->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('sku', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->typeFilter !== '', function ($query) {
                $query->where('type', $this->typeFilter);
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
        ];
    }
}
