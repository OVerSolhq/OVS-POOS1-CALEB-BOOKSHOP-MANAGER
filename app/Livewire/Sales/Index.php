<?php

namespace App\Livewire\Sales;

use App\Models\Location;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\SalesService;
use App\Support\Money;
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
#[Title('Sales')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $channelFilter = '';

    public string $locationFilter = '';

    public bool $showRecordForm = false;

    public string $recordLocationId = '';

    public string $recordChannel = 'walk_in';

    public string $recordCustomer = '';

    public string $recordPhone = '';

    public string $recordDiscount = '';

    public string $recordTax = '';

    public string $recordNotes = '';

    /** @var array<int, array{product_id: string, quantity: string}> */
    public array $basket = [
        ['product_id' => '', 'quantity' => ''],
    ];

    public function mount(): void
    {
        Gate::authorize('viewAny', Sale::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedChannelFilter(): void
    {
        $this->resetPage();
    }

    public function updatedLocationFilter(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Sale>
     */
    #[Computed]
    public function sales()
    {
        return Sale::query()
            ->with(['location', 'user', 'items'])
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('reference', 'like', '%'.$this->search.'%')
                        ->orWhere('customer_name', 'like', '%'.$this->search.'%')
                        ->orWhereHas('items', function ($item) {
                            $item->where('product_name', 'like', '%'.$this->search.'%');
                        });
                });
            })
            ->when($this->statusFilter !== '', function ($query) {
                $query->where('status', $this->statusFilter);
            })
            ->when($this->channelFilter !== '', function ($query) {
                $query->where('channel', $this->channelFilter);
            })
            ->when($this->locationFilter !== '', function ($query) {
                $query->where('location_id', $this->locationFilter);
            })
            ->latest('id')
            ->paginate(15);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        $today = Sale::query()
            ->where('status', 'completed')
            ->whereDate('created_at', today());

        return [
            'sales' => (clone $today)->count(),
            'revenue' => (int) (clone $today)->sum('total'),
            'copies' => (int) SaleItem::query()
                ->whereHas('sale', fn ($query) => $query->where('status', 'completed')->whereDate('created_at', today()))
                ->sum('quantity'),
            'returned' => Sale::query()->whereIn('status', ['refunded', 'voided'])->count(),
        ];
    }

    /**
     * The titles that can be sold, with the price in force.
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products()
    {
        return Product::query()
            ->with('prices')
            ->where('status', 'active')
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
     * The price in force for a title.
     */
    public function priceFor(int $productId): ?ProductPrice
    {
        $product = $this->products()->firstWhere('id', $productId);

        if (! $product instanceof Product) {
            return null;
        }

        return $product->currentPrice();
    }

    /**
     * What the customer pays for the basket, in minor units.
     */
    #[Computed]
    public function basketTotal(): int
    {
        $total = 0;

        foreach ($this->basket as $line) {
            $price = $this->priceFor((int) $line['product_id']);

            if ($price === null) {
                continue;
            }

            $total += $price->amount * (int) $line['quantity'];
        }

        $total -= $this->minorOrZero($this->recordDiscount);
        $total += $this->minorOrZero($this->recordTax);

        return max(0, $total);
    }

    /**
     * Open the counter sheet for a new sale.
     */
    public function startRecording(): void
    {
        Gate::authorize('create', Sale::class);

        $this->recordLocationId = $this->defaultLocationId();
        $this->recordChannel = 'walk_in';
        $this->basket = [['product_id' => '', 'quantity' => '']];

        $this->resetValidation();
        $this->showRecordForm = true;
    }

    /**
     * Add another line to the basket.
     */
    public function addLine(): void
    {
        $this->basket[] = ['product_id' => '', 'quantity' => ''];
    }

    /**
     * Take a line out of the basket.
     */
    public function removeLine(int $index): void
    {
        unset($this->basket[$index]);

        $this->basket = array_values($this->basket);
    }

    /**
     * Book the sale.
     *
     * @throws ValidationException
     */
    public function recordSale(SalesService $sales): void
    {
        $channel = $this->recordChannel === SalesService::CHANNEL_ORDER
            ? SalesService::CHANNEL_ORDER
            : SalesService::CHANNEL_WALK_IN;

        if ($channel === SalesService::CHANNEL_ORDER) {
            Gate::authorize('recordOrder', Sale::class);
        } else {
            Gate::authorize('create', Sale::class);
        }

        /** @var array{recordLocationId: string, recordChannel: string, recordCustomer: string|null, recordPhone: string|null, recordDiscount: string|null, recordTax: string|null, recordNotes: string|null, basket: array<int, array{product_id: string, quantity: string}>} $validated */
        $validated = $this->validate([
            'recordLocationId' => ['required', 'integer', 'exists:locations,id'],
            'recordChannel' => ['required', 'in:walk_in,order'],
            'recordCustomer' => ['nullable', 'string', 'max:255'],
            'recordPhone' => ['nullable', 'string', 'max:40'],
            'recordDiscount' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'recordTax' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'recordNotes' => ['nullable', 'string', 'max:1000'],
            'basket' => ['required', 'array', 'min:1'],
            'basket.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'basket.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $lines = [];

        foreach ($validated['basket'] as $line) {
            $lines[] = [
                'product_id' => (int) $line['product_id'],
                'quantity' => (int) $line['quantity'],
            ];
        }

        try {
            $sale = $sales->record(
                Location::findOrFail((int) $validated['recordLocationId']),
                $lines,
                $channel,
                $validated['recordCustomer'] !== '' ? $validated['recordCustomer'] : null,
                $validated['recordPhone'] !== '' ? $validated['recordPhone'] : null,
                null,
                $this->toMinor($validated['recordDiscount']),
                $this->toMinor($validated['recordTax']),
                $validated['recordNotes'] !== '' ? $validated['recordNotes'] : null,
            );
        } catch (ValidationException $exception) {
            $reasons = $exception->errors()['items'] ?? [];

            throw ValidationException::withMessages([
                'basket' => $reasons[0] ?? $exception->getMessage(),
            ]);
        }

        $this->reset([
            'recordLocationId',
            'recordChannel',
            'recordCustomer',
            'recordPhone',
            'recordDiscount',
            'recordTax',
            'recordNotes',
        ]);

        $this->basket = [['product_id' => '', 'quantity' => '']];
        $this->showRecordForm = false;
        $this->resetPage();

        session()->flash(
            'status',
            'Sale '.$sale->reference.' recorded for '.Money::of($sale->total, $sale->currency)->format().'.',
        );
    }

    /**
     * Hand a sale back and put the copies on the shelf.
     */
    public function refund(int $saleId, SalesService $sales): void
    {
        $sale = Sale::findOrFail($saleId);

        Gate::authorize('refund', $sale);

        try {
            $sales->refund($sale, 'Refunded at the counter.');
        } catch (ValidationException) {
            session()->flash('error', 'Only a completed sale can be refunded.');

            return;
        }

        session()->flash('status', 'Sale '.$sale->reference.' refunded. The copies are back on the shelf.');
    }

    /**
     * Cancel a sale that should never have been recorded.
     */
    public function voidSale(int $saleId, SalesService $sales): void
    {
        $sale = Sale::findOrFail($saleId);

        Gate::authorize('voidSale', $sale);

        try {
            $sales->voidSale($sale, 'Voided at the counter.');
        } catch (ValidationException) {
            session()->flash('error', 'Only a completed sale can be voided.');

            return;
        }

        session()->flash('status', 'Sale '.$sale->reference.' voided. The copies are back on the shelf.');
    }

    /**
     * The first branch in the list, used as the starting point for a form.
     */
    protected function defaultLocationId(): string
    {
        $location = $this->locations()->first();

        return $location === null ? '' : (string) $location->id;
    }

    /**
     * A money amount from the form, in minor units.
     */
    protected function toMinor(?string $amount): int
    {
        return $this->minorOrZero($amount);
    }

    /**
     * A money amount that may still be half typed, in minor units.
     */
    protected function minorOrZero(?string $amount): int
    {
        if ($amount === null || trim($amount) === '') {
            return 0;
        }

        try {
            return Money::fromDecimal($amount)->amount;
        } catch (\InvalidArgumentException) {
            return 0;
        }
    }
}
