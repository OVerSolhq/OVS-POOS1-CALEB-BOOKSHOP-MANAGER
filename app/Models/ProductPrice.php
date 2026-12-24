<?php

namespace App\Models;

use App\Support\Money;
use Database\Factories\ProductPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['product_id', 'amount', 'currency', 'effective_from', 'effective_to', 'is_active', 'created_by'])]
class ProductPrice extends Model
{
    /** @use HasFactory<ProductPriceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isInEffect(): bool
    {
        $now = now();

        return $this->is_active
            && Carbon::parse($this->effective_from)->lessThanOrEqualTo($now)
            && ($this->effective_to === null || Carbon::parse($this->effective_to)->greaterThan($now));
    }

    public function money(): Money
    {
        return Money::of($this->amount, $this->currency);
    }
}
