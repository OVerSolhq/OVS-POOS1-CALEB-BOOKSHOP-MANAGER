<?php

namespace App\Services;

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

    public const TYPE_SALE_RETURN = 'sale_return';

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Receive stock into the shop.
     *
     * @throws ValidationException
     */
    public function receive(Product $product, int $quantity, ?string $note = null): StockMovement
    {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'A receipt must add at least one copy.',
            ]);
        }

        return $this->record($product, self::TYPE_RECEIPT, $quantity, 0, $note);
    }

    /**
     * Move the count by a signed amount: positive to add, negative to remove.
     *
     * @throws ValidationException
     */
    public function adjust(Product $product, int $quantity, ?string $reason = null): StockMovement
    {
        if ($quantity === 0) {
            throw ValidationException::withMessages([
                'quantity' => 'An adjustment must move the count by at least one copy.',
            ]);
        }

        return $this->record($product, self::TYPE_ADJUSTMENT, $quantity, 0, $reason);
    }

    /**
     * Take copies off the shelf against a sale.
     *
     * @throws ValidationException
     */
    public function deduct(
        Product $product,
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
            self::TYPE_SALE,
            -$quantity,
            0,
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
            self::TYPE_SALE_RETURN,
            $quantity,
            0,
            $note,
            $referenceType,
            $referenceId
        );
    }

    /**
     * The copies physically on the shelf.
     */
    public function onHand(Product $product): int
    {
        return (int) StockLevel::query()
            ->where('product_id', $product->id)
            ->value('on_hand');
    }

    /**
     * The copies set aside for customers.
     *
     * Nothing is set aside until the order desk arrives, but the figure
     * is kept so the ledger does not have to be reshaped when it does.
     */
    public function reserved(Product $product): int
    {
        return (int) StockLevel::query()
            ->where('product_id', $product->id)
            ->value('reserved');
    }

    /**
     * The copies that may still be sold: on hand less the ones set aside.
     */
    public function available(Product $product): int
    {
        return $this->onHand($product) - $this->reserved($product);
    }

    /**
     * The sum of the ledger for a product. This is the truth the
     * materialised balances must always agree with.
     */
    public function ledgerOnHand(Product $product): int
    {
        return (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->sum('on_hand_delta');
    }

    /**
     * The sum of the set-aside copies recorded in the ledger for a product.
     */
    public function ledgerReserved(Product $product): int
    {
        return (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->sum('reserved_delta');
    }

    /**
     * The copies the ledger says can still be sold.
     */
    public function ledgerAvailable(Product $product): int
    {
        return $this->ledgerOnHand($product) - $this->ledgerReserved($product);
    }

    /**
     * Write a movement and move the balances with it, under a row lock so
     * that two people cannot spend the same copy twice.
     *
     * The ledger keeps two figures: what is on the shelf and what is set
     * aside. The second one is waiting for the order desk.
     *
     * @throws ValidationException
     */
    protected function record(
        Product $product,
        string $type,
        int $onHandDelta,
        int $reservedDelta = 0,
        ?string $note = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): StockMovement {
        return DB::transaction(function () use ($product, $type, $onHandDelta, $reservedDelta, $note, $referenceType, $referenceId): StockMovement {
            $level = $this->lockLevel($product);

            $onHand = (int) $level->on_hand + $onHandDelta;
            $reserved = (int) $level->reserved + $reservedDelta;

            if ($onHand < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Only '.$level->on_hand.' copies are on the shelf.',
                ]);
            }

            if ($reserved < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'More copies were set aside than are held back.',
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
     * The balance row for a product, locked for update.
     */
    protected function lockLevel(Product $product): StockLevel
    {
        try {
            $level = StockLevel::query()->firstOrCreate([
                'product_id' => $product->id,
            ], ['on_hand' => 0, 'reserved' => 0]);
        } catch (UniqueConstraintViolationException) {
            $level = StockLevel::query()
                ->where('product_id', $product->id)
                ->firstOrFail();
        }

        $locked = StockLevel::query()
            ->whereKey($level->getKey())
            ->lockForUpdate()
            ->first();

        return $locked ?? $level;
    }
}
