<?php

namespace App\Models;

use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['reference', 'channel', 'status', 'idempotency_key', 'location_id', 'customer_name', 'customer_phone', 'currency', 'subtotal', 'discount', 'tax', 'total', 'notes', 'user_id', 'completed_at', 'voided_at'])]
class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'discount' => 'integer',
            'tax' => 'integer',
            'total' => 'integer',
            'completed_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The holds this sale was booked against.
     *
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * The stock movements this sale produced.
     *
     * @return MorphMany<StockMovement, $this>
     */
    public function movements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Recalculate the stored totals from the sale items.
     */
    public function recalculateTotals(): void
    {
        $subtotal = (int) $this->items->sum(fn (SaleItem $item): int => $item->line_total);

        $this->forceFill([
            'subtotal' => $subtotal,
            'total' => $subtotal - (int) $this->discount + (int) $this->tax,
        ])->save();
    }
}
