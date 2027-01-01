<?php

namespace App\Livewire\Inventory;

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

    public bool $showReceiveForm = false;

    public string $receiveProductId = '';

    public string $receiveQuantity = '';

    public string $receiveNote = '';

    public bool $showAdjustForm = false;

    public string $adjustProductId = '';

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

    /**
     * @return LengthAwarePaginator<int, StockLevel>
     */
    #[Computed]
    public function stockLevels()
    {
        return StockLevel::query()
            ->with('product')
            ->when($this->search, function ($query) {
                $query->whereHas('product', function ($q) {
                    $q->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('sku', 'like', '%'.$this->search.'%');
                });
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
        return [
            'on_hand' => (int) StockLevel::query()->sum('on_hand'),
            'products' => (int) StockLevel::query()->distinct()->count('product_id'),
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
     * Open the receipt form, optionally for a product already on the shelf.
     */
    public function startReceive(int $productId = 0): void
    {
        Gate::authorize('receive', StockMovement::class);

        $this->receiveProductId = $productId > 0 ? (string) $productId : '';

        $this->resetValidation();
        $this->showReceiveForm = true;
    }

    /**
     * Open the adjustment form, optionally for a product already on the shelf.
     */
    public function startAdjust(int $productId = 0): void
    {
        Gate::authorize('adjust', StockMovement::class);

        $this->adjustProductId = $productId > 0 ? (string) $productId : '';

        $this->resetValidation();
        $this->showAdjustForm = true;
    }

    public function receiveStock(InventoryService $inventory): void
    {
        Gate::authorize('receive', StockMovement::class);

        /** @var array{receiveProductId: string, receiveQuantity: string, receiveNote: string|null} $validated */
        $validated = $this->validate([
            'receiveProductId' => ['required', 'integer', 'exists:products,id'],
            'receiveQuantity' => ['required', 'integer', 'min:1'],
            'receiveNote' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $inventory->receive(
                Product::findOrFail((int) $validated['receiveProductId']),
                (int) $validated['receiveQuantity'],
                $validated['receiveNote'],
            );
        } catch (ValidationException $exception) {
            $this->fail('receiveQuantity', $exception);
        }

        $this->reset(['receiveProductId', 'receiveQuantity', 'receiveNote']);
        $this->showReceiveForm = false;
        $this->resetPage();

        session()->flash('status', 'Stock received and written to the ledger.');
    }

    public function adjustStock(InventoryService $inventory): void
    {
        Gate::authorize('adjust', StockMovement::class);

        /** @var array{adjustProductId: string, adjustQuantity: string, adjustReason: string|null} $validated */
        $validated = $this->validate([
            'adjustProductId' => ['required', 'integer', 'exists:products,id'],
            'adjustQuantity' => ['required', 'string', 'regex:/^-?[1-9]\d*$/'],
            'adjustReason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $inventory->adjust(
                Product::findOrFail((int) $validated['adjustProductId']),
                (int) $validated['adjustQuantity'],
                $validated['adjustReason'],
            );
        } catch (ValidationException $exception) {
            $this->fail('adjustQuantity', $exception);
        }

        $this->reset(['adjustProductId', 'adjustQuantity', 'adjustReason']);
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
