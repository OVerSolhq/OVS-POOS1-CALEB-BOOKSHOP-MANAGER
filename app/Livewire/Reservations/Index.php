<?php

namespace App\Livewire\Reservations;

use App\Models\Location;
use App\Models\Product;
use App\Models\Reservation;
use App\Services\ReservationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Reservations')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'active';

    public string $locationFilter = '';

    public bool $showReserveForm = false;

    public string $reserveProductId = '';

    public string $reserveLocationId = '';

    public string $reserveQuantity = '';

    public string $reserveCustomer = '';

    public string $reservePhone = '';

    public string $reserveHours = '48';

    public string $reserveNotes = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Reservation::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedLocationFilter(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Reservation>
     */
    #[Computed]
    public function reservations()
    {
        return Reservation::query()
            ->with(['product', 'location', 'user'])
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('reference', 'like', '%'.$this->search.'%')
                        ->orWhere('customer_name', 'like', '%'.$this->search.'%')
                        ->orWhereHas('product', function ($p) {
                            $p->where('name', 'like', '%'.$this->search.'%');
                        });
                });
            })
            ->when($this->statusFilter !== 'all', function ($query) {
                $query->where('status', $this->statusFilter);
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
        return [
            'active' => Reservation::query()->where('status', 'active')->count(),
            'copies' => (int) Reservation::query()->where('status', 'active')->sum('quantity'),
            'closed' => Reservation::query()->whereIn('status', ['released', 'expired', 'fulfilled'])->count(),
            'expiring' => Reservation::query()
                ->where('status', 'active')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now()->addDay())
                ->count(),
        ];
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products()
    {
        return Product::query()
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

    public function reserve(ReservationService $reservations): void
    {
        Gate::authorize('create', Reservation::class);

        /** @var array{reserveProductId: string, reserveLocationId: string, reserveQuantity: string, reserveCustomer: string, reservePhone: string, reserveHours: string, reserveNotes: string} $validated */
        $validated = $this->validate([
            'reserveProductId' => ['required', 'integer', 'exists:products,id'],
            'reserveLocationId' => ['required', 'integer', 'exists:locations,id'],
            'reserveQuantity' => ['required', 'integer', 'min:1'],
            'reserveCustomer' => ['nullable', 'string', 'max:255'],
            'reservePhone' => ['nullable', 'string', 'max:40'],
            'reserveHours' => ['required', 'integer', 'min:1', 'max:720'],
            'reserveNotes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $reservations->reserve(
                Product::findOrFail((int) $validated['reserveProductId']),
                Location::findOrFail((int) $validated['reserveLocationId']),
                (int) $validated['reserveQuantity'],
                $validated['reserveCustomer'] !== '' ? $validated['reserveCustomer'] : null,
                $validated['reservePhone'] !== '' ? $validated['reservePhone'] : null,
                Carbon::now()->addHours((int) $validated['reserveHours']),
                $validated['reserveNotes'] !== '' ? $validated['reserveNotes'] : null,
            );
        } catch (ValidationException $exception) {
            $this->fail('reserveQuantity', $exception);
        }

        $this->reset([
            'reserveProductId',
            'reserveLocationId',
            'reserveQuantity',
            'reserveCustomer',
            'reservePhone',
            'reserveHours',
            'reserveNotes',
        ]);
        $this->showReserveForm = false;
        $this->resetPage();

        session()->flash('status', 'The copies are set aside and held for the customer.');
    }

    public function release(int $reservationId, ReservationService $reservations): void
    {
        $reservation = Reservation::findOrFail($reservationId);

        Gate::authorize('release', $reservation);

        try {
            $reservations->release($reservation, 'Released by staff.');
        } catch (ValidationException) {
            session()->flash('error', 'This hold has already been closed.');

            return;
        }

        session()->flash('status', 'Hold released. The copies are back on the shelf.');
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
