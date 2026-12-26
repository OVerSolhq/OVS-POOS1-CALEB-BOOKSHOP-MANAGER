<?php

namespace App\Livewire\Inventory;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Stock')]
class Stock extends Component
{
    use WithPagination;

    public string $search = '';

    public string $locationFilter = '';

    public bool $showReceiveForm = false;

    public string $receiveProductId = '';

    public string $receiveLocationId = '';

    public string $receiveQuantity = '';

    public string $receiveNote = '';

    public bool $showAdjustForm = false;

    public string $adjustProductId = '';

    public string $adjustLocationId = '';

    public string $adjustQuantity = '';

    public string $adjustReason = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', StockMovement::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedLocationFilter(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, StockLevel>
     */
    #[Computed]
    public function stockLevels()
    {
        return StockLevel::query()
            ->with(['product', 'location'])
            ->when($this->search, function ($query) {
                $query->whereHas('product', function ($q) {
                    $q->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('sku', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->locationFilter !== '', function ($query) {
                $query->where('location_id', $this->locationFilter);
            })
            ->orderByDesc('on_hand')
            ->orderBy('product_id')
            ->paginate(15);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        $onHand = (int) StockLevel::query()->sum('on_hand');
        $reserved = (int) StockLevel::query()->sum('reserved');

        return [
            'on_hand' => $onHand,
            'reserved' => $reserved,
            'available' => $onHand - $reserved,
            'titles' => StockLevel::query()->distinct()->count('product_id'),
            'locations' => Location::query()->where('is_active', true)->count(),
            'today' => StockMovement::query()->whereDate('created_at', today())->count(),
        ];
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products()
    {
        return Product::query()
            ->orderBy('status')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Location>
     */
    #[Computed]
    public function locations()
    {
        return Location::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * Open the receipt form, optionally for a title already on the shelf.
     */
    public function startReceive(int $productId = 0, ?int $locationId = null): void
    {
        Gate::authorize('receive', StockMovement::class);

        $this->receiveProductId = $productId > 0 ? (string) $productId : '';
        $this->receiveLocationId = $locationId !== null ? (string) $locationId : $this->defaultLocationId();

        $this->resetValidation();
        $this->showReceiveForm = true;
    }

    /**
     * Open the adjustment form, optionally for a title already on the shelf.
     */
    public function startAdjust(int $productId = 0, ?int $locationId = null): void
    {
        Gate::authorize('adjust', StockMovement::class);

        $this->adjustProductId = $productId > 0 ? (string) $productId : '';
        $this->adjustLocationId = $locationId !== null ? (string) $locationId : $this->defaultLocationId();

        $this->resetValidation();
        $this->showAdjustForm = true;
    }

    /**
     * The first branch in the list, used as the starting point for a form.
     */
    protected function defaultLocationId(): string
    {
        $location = $this->locations()->first();

        return $location === null ? '' : (string) $location->id;
    }

    public function receiveStock(InventoryService $inventory): void
    {
        Gate::authorize('receive', StockMovement::class);

        /** @var array{receiveProductId: string, receiveLocationId: string, receiveQuantity: string, receiveNote: string|null} $validated */
        $validated = $this->validate([
            'receiveProductId' => ['required', 'integer', 'exists:products,id'],
            'receiveLocationId' => ['required', 'integer', 'exists:locations,id'],
            'receiveQuantity' => ['required', 'integer', 'min:1'],
            'receiveNote' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $inventory->receive(
                Product::findOrFail((int) $validated['receiveProductId']),
                Location::findOrFail((int) $validated['receiveLocationId']),
                (int) $validated['receiveQuantity'],
                $validated['receiveNote'],
            );
        } catch (ValidationException $exception) {
            $this->fail('receiveQuantity', $exception);
        }

        $this->reset(['receiveProductId', 'receiveLocationId', 'receiveQuantity', 'receiveNote']);
        $this->showReceiveForm = false;
        $this->resetPage();

        session()->flash('status', 'Stock received and written to the ledger.');
    }

    public function adjustStock(InventoryService $inventory): void
    {
        Gate::authorize('adjust', StockMovement::class);

        /** @var array{adjustProductId: string, adjustLocationId: string, adjustQuantity: string, adjustReason: string|null} $validated */
        $validated = $this->validate([
            'adjustProductId' => ['required', 'integer', 'exists:products,id'],
            'adjustLocationId' => ['required', 'integer', 'exists:locations,id'],
            'adjustQuantity' => ['required', 'string', 'regex:/^-?[1-9]\d*$/'],
            'adjustReason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $inventory->adjust(
                Product::findOrFail((int) $validated['adjustProductId']),
                Location::findOrFail((int) $validated['adjustLocationId']),
                (int) $validated['adjustQuantity'],
                $validated['adjustReason'],
            );
        } catch (ValidationException $exception) {
            $this->fail('adjustQuantity', $exception);
        }

        $this->reset(['adjustProductId', 'adjustLocationId', 'adjustQuantity', 'adjustReason']);
        $this->showAdjustForm = false;
        $this->resetPage();

        session()->flash('status', 'Stock adjusted and written to the ledger.');
    }

    /**
     * Put the service's refusal in front of the field that caused it.
     */
    protected function fail(string $field, ValidationException $exception): never
    {
        $messages = $exception->errors();
        $reasons = $messages['quantity'] ?? [];

        throw ValidationException::withMessages([
            $field => $reasons[0] ?? $exception->getMessage(),
        ]);
    }
}
