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

        return $this->record($product, $location, self::TYPE_RECEIPT, $quantity, $note);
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

        return $this->record($product, $location, self::TYPE_ADJUSTMENT, $quantity, $reason);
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
            null,
            $referenceType,
            $referenceId
        );
    }

    /**
     * Take copies off the shelf to hold for a customer. Held copies are no
     * longer sellable, so they leave the balance until the hold is released.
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
            -$quantity,
            null,
            $referenceType,
            $referenceId
        );
    }

    /**
     * Put held copies back on the shelf.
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
            $quantity,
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
            $note,
            $referenceType,
            $referenceId
        );
    }

    /**
     * The number of copies on the shelf at a location.
     */
    public function balance(Product $product, Location $location): int
    {
        return (int) StockLevel::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->value('quantity');
    }

    /**
     * The sum of the ledger for a product at a location. This is the
     * truth the materialised balance must always agree with.
     */
    public function ledgerBalance(Product $product, Location $location): int
    {
        return (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->sum('quantity');
    }

    /**
     * Write a movement and move the balance with it, under a row lock so
     * that two people cannot spend the same copy twice.
     *
     * @throws ValidationException
     */
    protected function record(
        Product $product,
        Location $location,
        string $type,
        int $quantity,
        ?string $note = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): StockMovement {
        return DB::transaction(function () use ($product, $location, $type, $quantity, $note, $referenceType, $referenceId): StockMovement {
            $level = $this->lockLevel($product, $location);

            $balance = $level->quantity + $quantity;

            if ($balance < 0) {
                throw ValidationException::withMessages([
                    'quantity' => "Only {$level->quantity} copies are on the shelf.",
                ]);
            }

            $level->update(['quantity' => $balance]);

            $movement = StockMovement::create([
                'product_id' => $product->id,
                'location_id' => $location->id,
                'type' => $type,
                'quantity' => $quantity,
                'balance_after' => $balance,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'note' => $note,
                'user_id' => Auth::id(),
            ]);

            $this->audit->log('stock.'.$type, $product, [], [
                'location_id' => $location->id,
                'quantity' => $quantity,
                'balance_after' => $balance,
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
            ], ['quantity' => 0]);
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
