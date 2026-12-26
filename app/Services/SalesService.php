<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\StockLevel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesService
{
    public const CHANNEL_WALK_IN = 'walk_in';

    public const CHANNEL_ORDER = 'order';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InventoryService $inventory,
        private readonly ReservationService $reservations,
    ) {}

    /**
     * Record a sale.
     *
     * One engine serves the counter and the order desk alike: the channel
     * says where the sale came from, everything else is identical. The
     * stock rows are locked in a fixed order so two sales can never spend
     * the same copy, and an idempotency key means a repeated request can
     * never book the same sale twice.
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $lines
     *
     * @throws ValidationException
     */
    public function record(
        Location $location,
        array $lines,
        string $channel = self::CHANNEL_WALK_IN,
        ?string $customerName = null,
        ?string $customerPhone = null,
        ?string $idempotencyKey = null,
        int $discount = 0,
        int $tax = 0,
        ?string $notes = null,
        ?Reservation $reservation = null,
    ): Sale {
        $key = ($idempotencyKey !== null && $idempotencyKey !== '')
            ? $idempotencyKey
            : 'sale-'.Str::uuid()->toString();

        $existing = Sale::query()->where('idempotency_key', $key)->first();

        if ($existing instanceof Sale) {
            return $existing;
        }

        $lines = $this->normaliseLines($lines);

        if ($lines === []) {
            throw ValidationException::withMessages([
                'items' => 'A sale needs at least one title.',
            ]);
        }

        try {
            return DB::transaction(function () use ($location, $lines, $channel, $customerName, $customerPhone, $key, $discount, $tax, $notes, $reservation): Sale {
                return $this->write($location, $lines, $channel, $customerName, $customerPhone, $key, $discount, $tax, $notes, $reservation);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = Sale::query()->where('idempotency_key', $key)->first();

            if ($existing instanceof Sale) {
                return $existing;
            }

            throw $exception;
        }
    }

    /**
     * Hand a completed sale back to the customer and put the copies on the shelf.
     *
     * @throws ValidationException
     */
    public function refund(Sale $sale, ?string $reason = null): Sale
    {
        return $this->returnCopies($sale, 'refunded', 'sale.refunded', $reason);
    }

    /**
     * Cancel a sale that should never have been recorded.
     *
     * @throws ValidationException
     */
    public function voidSale(Sale $sale, ?string $reason = null): Sale
    {
        return $this->returnCopies($sale, 'voided', 'sale.voided', $reason);
    }

    /**
     * Write the sale, its lines and the stock movements that follow from it.
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $lines
     */
    protected function write(
        Location $location,
        array $lines,
        string $channel,
        ?string $customerName,
        ?string $customerPhone,
        string $idempotencyKey,
        int $discount,
        int $tax,
        ?string $notes,
        ?Reservation $reservation,
    ): Sale {
        if ($discount < 0 || $tax < 0) {
            throw ValidationException::withMessages([
                'discount' => 'A discount or a tax cannot be negative.',
            ]);
        }

        $products = $this->resolveProducts($lines);
        $prices = $this->resolvePrices($products);

        $this->assertReservationFits($reservation, $lines, $location);

        $balances = $this->lockStock($location, array_keys($products));

        foreach ($lines as $line) {
            $product = $products[$line['product_id']];

            if ($this->coversReservation($reservation, $product)) {
                continue;
            }

            $available = $balances[$product->id]['available'] ?? 0;

            if ($available < $line['quantity']) {
                throw ValidationException::withMessages([
                    'items' => "Only {$available} cop".($available === 1 ? 'y' : 'ies')." of {$product->name} are available.",
                ]);
            }
        }

        $subtotal = 0;

        foreach ($lines as $line) {
            $subtotal += $prices[$line['product_id']] * $line['quantity'];
        }

        if ($discount > $subtotal) {
            throw ValidationException::withMessages([
                'discount' => 'The discount is larger than the sale it belongs to.',
            ]);
        }

        $sale = Sale::create([
            'reference' => $this->reference(),
            'channel' => $channel,
            'status' => 'completed',
            'idempotency_key' => $idempotencyKey,
            'location_id' => $location->id,
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone,
            'currency' => (string) config('app.currency', 'NGN'),
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'total' => $subtotal - $discount + $tax,
            'notes' => $notes,
            'user_id' => Auth::id(),
            'completed_at' => now(),
            'voided_at' => null,
        ]);

        foreach ($lines as $line) {
            $product = $products[$line['product_id']];
            $unitPrice = $prices[$line['product_id']];

            $sale->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $line['quantity'],
                'unit_price' => $unitPrice,
                'line_total' => $unitPrice * $line['quantity'],
            ]);

            if ($this->coversReservation($reservation, $product)) {
                // The hold has already set these copies aside. Handing them over
                // takes them off the shelf and closes the hold in one step.
                $this->inventory->consume($product, $location, $line['quantity'], Sale::class, $sale->id);

                continue;
            }

            $this->inventory->deduct($product, $location, $line['quantity'], Sale::class, $sale->id);
        }

        $sale->load('items');
        $sale->recalculateTotals();

        if ($reservation instanceof Reservation) {
            $this->reservations->fulfil($reservation, $sale);
        }

        $this->audit->log('sale.recorded', $sale, [], [
            'reference' => $sale->reference,
            'channel' => $sale->channel,
            'total' => $sale->total,
            'currency' => $sale->currency,
            'lines' => count($lines),
        ]);

        return $sale;
    }

    /**
     * Put the copies of a returned sale back on the shelf.
     *
     * @throws ValidationException
     */
    protected function returnCopies(Sale $sale, string $status, string $event, ?string $reason): Sale
    {
        if ($sale->status !== 'completed') {
            throw ValidationException::withMessages([
                'status' => 'Only a completed sale can be returned.',
            ]);
        }

        return DB::transaction(function () use ($sale, $status, $event, $reason): Sale {
            $sale->loadMissing(['items.product', 'location', 'reservations']);

            foreach ($sale->items as $item) {
                $product = $item->product;

                if (! $product instanceof Product) {
                    continue;
                }

                $this->inventory->returnCopies(
                    $product,
                    $sale->location,
                    $item->quantity,
                    Sale::class,
                    $sale->id,
                    $reason,
                );
            }

            $sale->forceFill([
                'status' => $status,
                'voided_at' => $status === 'voided' ? now() : $sale->voided_at,
                'notes' => $this->appendReason($sale->notes, $reason),
            ])->save();

            foreach ($sale->reservations as $reservation) {
                // The hold was taken over by this sale, so it closes with it.
                $reservation->forceFill(['status' => 'refunded'])->save();
            }

            $this->audit->log($event, $sale, ['status' => 'completed'], [
                'status' => $status,
                'reason' => $reason,
            ]);

            return $sale;
        });
    }

    /**
     * Merge repeated titles and put the lines in a fixed order.
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $lines
     * @return array<int, array{product_id: int, quantity: int}>
     *
     * @throws ValidationException
     */
    protected function normaliseLines(array $lines): array
    {
        $quantities = [];

        foreach ($lines as $line) {
            $productId = (int) $line['product_id'];
            $quantity = (int) $line['quantity'];

            if ($productId <= 0 || $quantity <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Every line needs a title and at least one copy.',
                ]);
            }

            $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
        }

        ksort($quantities);

        $normalised = [];

        foreach ($quantities as $productId => $quantity) {
            $normalised[] = ['product_id' => $productId, 'quantity' => $quantity];
        }

        return $normalised;
    }

    /**
     * The titles on the sale, in the order they were asked for.
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $lines
     * @return array<int, Product>
     *
     * @throws ValidationException
     */
    protected function resolveProducts(array $lines): array
    {
        $ids = array_map(fn (array $line): int => $line['product_id'], $lines);

        $found = Product::query()->whereIn('id', $ids)->get()->keyBy('id');

        $products = [];

        foreach ($ids as $id) {
            $product = $found->get($id);

            if (! $product instanceof Product) {
                throw ValidationException::withMessages([
                    'items' => 'One of the titles on this sale no longer exists.',
                ]);
            }

            if ($product->isArchived()) {
                throw ValidationException::withMessages([
                    'items' => "{$product->name} is no longer in the catalogue.",
                ]);
            }

            $products[$id] = $product;
        }

        return $products;
    }

    /**
     * The price in force for every title on the sale, in minor units.
     *
     * @param  array<int, Product>  $products
     * @return array<int, int>
     *
     * @throws ValidationException
     */
    protected function resolvePrices(array $products): array
    {
        $prices = [];

        foreach ($products as $product) {
            $price = $product->currentPrice();

            if (! $price) {
                throw ValidationException::withMessages([
                    'items' => "{$product->name} has no price in force, so it cannot be sold.",
                ]);
            }

            $prices[$product->id] = (int) $price->amount;
        }

        return $prices;
    }

    /**
     * Lock the stock rows for every title on the sale, lowest title first,
     * so two sales running at once can never lock each other out.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, array{on_hand: int, reserved: int, available: int}>
     */
    protected function lockStock(Location $location, array $productIds): array
    {
        $rows = StockLevel::query()
            ->where('location_id', $location->id)
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get();

        $balances = [];

        foreach ($rows as $row) {
            $balances[$row->product_id] = [
                'on_hand' => (int) $row->on_hand,
                'reserved' => (int) $row->reserved,
                'available' => (int) $row->on_hand - (int) $row->reserved,
            ];
        }

        return $balances;
    }

    /**
     * A hold may only be sold on as a whole, for the copies it is holding.
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $lines
     *
     * @throws ValidationException
     */
    protected function assertReservationFits(?Reservation $reservation, array $lines, Location $location): void
    {
        if (! $reservation instanceof Reservation) {
            return;
        }

        if ($reservation->status !== 'active') {
            throw ValidationException::withMessages([
                'items' => 'That hold has already been closed.',
            ]);
        }

        if ($reservation->location_id !== $location->id) {
            throw ValidationException::withMessages([
                'items' => 'That hold belongs to another branch.',
            ]);
        }

        if (count($lines) !== 1) {
            throw ValidationException::withMessages([
                'items' => 'A sale against a hold can only carry the held title.',
            ]);
        }

        $line = $lines[0];

        if ($line['product_id'] !== $reservation->product_id || $line['quantity'] !== $reservation->quantity) {
            throw ValidationException::withMessages([
                'items' => 'A sale against a hold must be for exactly the copies being held.',
            ]);
        }
    }

    /**
     * Is this title the one the hold is holding?
     */
    protected function coversReservation(?Reservation $reservation, Product $product): bool
    {
        return $reservation instanceof Reservation
            && $reservation->product_id === $product->id;
    }

    /**
     * A reference that no other sale uses.
     */
    protected function reference(): string
    {
        do {
            $reference = 'SAL-'.now()->format('ymd').'-'.Str::upper(Str::random(5));
        } while (Sale::query()->where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * Keep the reason for a return on the sale itself.
     */
    protected function appendReason(?string $notes, ?string $reason): ?string
    {
        if ($reason === null || $reason === '') {
            return $notes;
        }

        return trim(($notes ?? '').' '.$reason);
    }
}
