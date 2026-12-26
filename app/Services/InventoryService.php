<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_SALE = 'sale';

    public const TYPE_RESERVATION_HOLD = 'reservation_hold';

    public const TYPE_RESERVATION_RELEASE = 'reservation_release';

    public const TYPE_SALE_RETURN = 'sale_return';

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Receive stock into a location.
     *
     * @throws ValidationException
     */
    public function receive(Product $product, Location $location, int $quantity, ?string $note = null): StockMovement
    {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'A receipt must add at least one copy.',
            ]);
        }

        return $this->record($product, $location, self::TYPE_RECEIPT, $quantity, 0, $note);
    }

    /**
     * Move the count by a signed amount: positive to add, negative to remove.
     *
     * @throws ValidationException
     */
    public function adjust(Product $product, Location $location, int $quantity, ?string $reason = null): StockMovement
    {
        if ($quantity === 0) {
            throw ValidationException::withMessages([
                'quantity' => 'An adjustment must move the count by at least one copy.',
            ]);
        }

        return $this->record($product, $location, self::TYPE_ADJUSTMENT, $quantity, 0, $reason);
    }

    /**
     * Take copies off the shelf against a sale.
     *
     * @throws ValidationException
     */
    public function deduct(
        Product $product,
        Location $location,
        int $quantity,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): StockMovement {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'A sale must take at least one copy.',
            ]);
        }

        return $this->record(
            $product,
            $location,
            self::TYPE_SALE,
            -$quantity,
            0,
            null,
            $referenceType,
            $referenceId
        );
    }

    /**
     * Set copies aside for a customer.
     *
     * The copies stay on the shelf, so the count the manager can see does
     * not move. They stop being sellable, so the reserved figure rises and
     * the available figure falls.
     *
     * @throws ValidationException
     */
    public function hold(
        Product $product,
        Location $location,
        int $quantity,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): StockMovement {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'A hold must set aside at least one copy.',
            ]);
        }

        return $this->record(
            $product,
            $location,
            self::TYPE_RESERVATION_HOLD,
            0,
            $quantity,
            null,
            $referenceType,
            $referenceId
        );
    }

    /**
     * Put held copies back on the market.
     *
     * @throws ValidationException
     */
    public function unhold(
        Product $product,
        Location $location,
        int $quantity,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): StockMovement {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'A hold must set aside at least one copy.',
            ]);
        }

        return $this->record(
            $product,
            $location,
            self::TYPE_RESERVATION_RELEASE,
            0,
            -$quantity,
            null,
            $referenceType,
            $referenceId
        );
    }

    /**
     * Hand held copies over to a customer.
     *
     * The copies leave the shelf and stop being held, so on hand and
     * reserved fall together and the available figure does not move.
     *
     * @throws ValidationException
     */
    public function consume(
        Product $product,
        Location $location,
        int $quantity,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): StockMovement {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'A sale must take at least one copy.',
            ]);
        }

        return $this->record(
            $product,
            $location,
            self::TYPE_SALE,
            -$quantity,
            -$quantity,
            null,
            $referenceType,
            $referenceId
        );
    }

    /**
     * Put copies back on the shelf after a sale is returned.
     *
     * @throws ValidationException
     */
    public function returnCopies(
        Product $product,
        Location $location,
        int $quantity,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $note = null,
    ): StockMovement {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'A return must bring back at least one copy.',
            ]);
        }

        return $this->record(
            $product,
            $location,
            self::TYPE_SALE_RETURN,
            $quantity,
            0,
            $note,
            $referenceType,
            $referenceId
        );
    }

    /**
     * The copies physically on the shelf at a location.
     */
    public function onHand(Product $product, Location $location): int
    {
        return (int) StockLevel::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->value('on_hand');
    }

    /**
     * The copies set aside for customers at a location.
     */
    public function reserved(Product $product, Location $location): int
    {
        return (int) StockLevel::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->value('reserved');
    }

    /**
     * The copies that may still be sold: on hand less the ones being held.
     */
    public function available(Product $product, Location $location): int
    {
        return $this->onHand($product, $location) - $this->reserved($product, $location);
    }

    /**
     * The sum of the ledger for a product at a location. This is the
     * truth the materialised balances must always agree with.
     */
    public function ledgerOnHand(Product $product, Location $location): int
    {
        return (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->sum('on_hand_delta');
    }

    /**
     * The sum of the held copies recorded in the ledger for a product at
     * a location.
     */
    public function ledgerReserved(Product $product, Location $location): int
    {
        return (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->sum('reserved_delta');
    }

    /**
     * The copies the ledger says can still be sold: on hand less the ones
     * being held.
     */
    public function ledgerAvailable(Product $product, Location $location): int
    {
        return $this->ledgerOnHand($product, $location) - $this->ledgerReserved($product, $location);
    }

    /**
     * Write a movement and move the balances with it, under a row lock so
     * that two people cannot spend the same copy twice.
     *
     * @throws ValidationException
     */
    protected function record(
        Product $product,
        Location $location,
        string $type,
        int $onHandDelta,
        int $reservedDelta = 0,
        ?string $note = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): StockMovement {
        return DB::transaction(function () use ($product, $location, $type, $onHandDelta, $reservedDelta, $note, $referenceType, $referenceId): StockMovement {
            $level = $this->lockLevel($product, $location);

            $onHand = (int) $level->on_hand + $onHandDelta;
            $reserved = (int) $level->reserved + $reservedDelta;

            if ($onHand < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Only '.$level->on_hand.' copies are on the shelf.',
                ]);
            }

            if ($reserved < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'That hold is larger than the copies set aside.',
                ]);
            }

            if ($reserved > $onHand) {
                throw ValidationException::withMessages([
                    'quantity' => 'Only '.(int) $level->available().' copies are available.',
                ]);
            }

            $level->update([
                'on_hand' => $onHand,
                'reserved' => $reserved,
            ]);

            $movement = StockMovement::create([
                'product_id' => $product->id,
                'location_id' => $location->id,
                'type' => $type,
                'on_hand_delta' => $onHandDelta,
                'on_hand_after' => $onHand,
                'reserved_delta' => $reservedDelta,
                'reserved_after' => $reserved,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'note' => $note,
                'user_id' => Auth::id(),
            ]);

            $this->audit->log('stock.'.$type, $product, [], [
                'location_id' => $location->id,
                'on_hand_change' => $onHandDelta,
                'reserved_change' => $reservedDelta,
                'on_hand_after' => $onHand,
                'reserved_after' => $reserved,
                'available_after' => $onHand - $reserved,
                'movement_id' => $movement->id,
            ]);

            return $movement;
        });
    }

    /**
     * The balance row for a product at a location, locked for update.
     */
    protected function lockLevel(Product $product, Location $location): StockLevel
    {
        try {
            $level = StockLevel::query()->firstOrCreate([
                'product_id' => $product->id,
                'location_id' => $location->id,
            ], ['on_hand' => 0, 'reserved' => 0]);
        } catch (UniqueConstraintViolationException) {
            $level = StockLevel::query()
                ->where('product_id', $product->id)
                ->where('location_id', $location->id)
                ->firstOrFail();
        }

        $locked = StockLevel::query()
            ->whereKey($level->getKey())
            ->lockForUpdate()
            ->first();

        return $locked ?? $level;
    }
}
