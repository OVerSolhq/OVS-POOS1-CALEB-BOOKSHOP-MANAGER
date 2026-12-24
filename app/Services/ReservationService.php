<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Sale;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    /**
     * The number of hours a hold lasts when nobody says otherwise.
     */
    public const DEFAULT_HOLD_HOURS = 48;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InventoryService $inventory,
    ) {}

    /**
     * Set copies aside for a customer.
     *
     * The copies leave the shelf the moment the hold is made, so a title
     * that is spoken for cannot be sold twice. Releasing the hold puts them
     * back, with a matching pair of ledger entries.
     *
     * @throws ValidationException
     */
    public function reserve(
        Product $product,
        Location $location,
        int $quantity,
        ?string $customerName = null,
        ?string $customerPhone = null,
        ?CarbonInterface $expiresAt = null,
        ?string $notes = null,
    ): Reservation {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'A hold must set aside at least one copy.',
            ]);
        }

        return DB::transaction(function () use ($product, $location, $quantity, $customerName, $customerPhone, $expiresAt, $notes): Reservation {
            $reservation = Reservation::create([
                'reference' => $this->reference(),
                'product_id' => $product->id,
                'location_id' => $location->id,
                'quantity' => $quantity,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'status' => 'active',
                'expires_at' => $expiresAt ?? now()->addHours(self::DEFAULT_HOLD_HOURS),
                'sale_id' => null,
                'user_id' => Auth::id(),
                'notes' => $notes,
            ]);

            $this->inventory->hold($product, $location, $quantity, Reservation::class, $reservation->id);

            $this->audit->log('reservation.created', $reservation, [], [
                'reference' => $reservation->reference,
                'product_id' => $product->id,
                'quantity' => $quantity,
                'expires_at' => $reservation->expires_at ? Carbon::parse($reservation->expires_at)->toDateTimeString() : null,
            ]);

            return $reservation;
        });
    }

    /**
     * Release a hold early and put the copies back on the shelf.
     *
     * @throws ValidationException
     */
    public function release(Reservation $reservation, ?string $reason = null): Reservation
    {
        return $this->giveBack($reservation, 'released', $reason);
    }

    /**
     * Release a hold whose time has run out.
     *
     * @throws ValidationException
     */
    public function expire(Reservation $reservation, ?string $reason = null): Reservation
    {
        return $this->giveBack($reservation, 'expired', $reason);
    }

    /**
     * Close a hold against a sale that has taken the copies.
     *
     * The copies left the shelf when the hold was made, so there is nothing
     * left to move: the sale simply takes them over.
     *
     * @throws ValidationException
     */
    public function fulfil(Reservation $reservation, Sale $sale): Reservation
    {
        $this->assertOpen($reservation);

        return DB::transaction(function () use ($reservation, $sale): Reservation {
            $reservation->update([
                'status' => 'fulfilled',
                'sale_id' => $sale->id,
            ]);

            $this->audit->log('reservation.fulfilled', $reservation, ['status' => 'active'], [
                'status' => 'fulfilled',
                'sale_id' => $sale->id,
            ]);

            return $reservation;
        });
    }

    /**
     * Release every hold whose time has run out.
     *
     * @return int The number of holds released.
     */
    public function expireDue(): int
    {
        $released = 0;

        foreach (Reservation::query()->expired()->get() as $reservation) {
            $this->expire($reservation, 'The hold ran out.');
            $released++;
        }

        return $released;
    }

    /**
     * Put the copies back and close the hold.
     *
     * @throws ValidationException
     */
    protected function giveBack(Reservation $reservation, string $status, ?string $reason): Reservation
    {
        $this->assertOpen($reservation);

        return DB::transaction(function () use ($reservation, $status, $reason): Reservation {
            $this->inventory->unhold(
                $reservation->product,
                $reservation->location,
                $reservation->quantity,
                Reservation::class,
                $reservation->id,
            );

            $reservation->update(['status' => $status]);

            $this->audit->log('reservation.'.$status, $reservation, ['status' => 'active'], [
                'status' => $status,
                'reason' => $reason,
            ]);

            return $reservation;
        });
    }

    /**
     * A hold can only be closed while it is still open.
     *
     * @throws ValidationException
     */
    protected function assertOpen(Reservation $reservation): void
    {
        if ($reservation->status !== 'active') {
            throw ValidationException::withMessages([
                'status' => 'This hold has already been closed.',
            ]);
        }
    }

    /**
     * A reference that no other reservation uses.
     */
    protected function reference(): string
    {
        do {
            $reference = 'RES-'.now()->format('ymd').'-'.Str::upper(Str::random(5));
        } while (Reservation::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
