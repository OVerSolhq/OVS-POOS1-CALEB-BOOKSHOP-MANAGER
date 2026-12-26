<?php

namespace App\Models;

use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

#[Fillable(['product_id', 'location_id', 'type', 'on_hand_delta', 'on_hand_after', 'reserved_delta', 'reserved_after', 'reference_type', 'reference_id', 'note', 'user_id'])]
class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    /**
     * Movements are append-only: there is no updated_at column.
     */
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'on_hand_delta' => 'integer',
            'on_hand_after' => 'integer',
            'reserved_delta' => 'integer',
            'reserved_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Stock movements are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Stock movements are immutable.');
        });
    }

    /**
     * A readable name for the kind of movement.
     */
    public function typeLabel(): string
    {
        return ucfirst(str_replace('_', ' ', $this->type));
    }

    /**
     * The copies that could still be sold once this movement was written.
     */
    public function availableAfter(): int
    {
        return (int) $this->on_hand_after - (int) $this->reserved_after;
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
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
     * The sale or reservation this movement belongs to.
     *
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
