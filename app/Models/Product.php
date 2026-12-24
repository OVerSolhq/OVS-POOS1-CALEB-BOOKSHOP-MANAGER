<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['category_id', 'sku', 'name', 'description', 'status', 'archived_at'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<ProductPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    /**
     * @return HasMany<StockLevel, $this>
     */
    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }

    /**
     * The price in force right now, if the product has one.
     */
    public function currentPrice(): ?ProductPrice
    {
        return $this->prices
            ->filter(fn (ProductPrice $price): bool => $price->isInEffect())
            ->sortByDesc(fn (ProductPrice $price): int => Carbon::parse($price->effective_from)->getTimestamp())
            ->first();
    }

    /**
     * Units on hand at the given location.
     */
    public function stockAt(Location $location): int
    {
        return (int) ($this->stockLevels()
            ->where('location_id', $location->id)
            ->value('quantity') ?? 0);
    }
}
