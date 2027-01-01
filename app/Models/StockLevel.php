<?php

namespace App\Models;

use Database\Factories\StockLevelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'on_hand', 'reserved'])]
class StockLevel extends Model
{
    /** @use HasFactory<StockLevelFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'on_hand' => 'integer',
            'reserved' => 'integer',
        ];
    }

    /**
     * The copies that may still be sold: on hand less the ones set aside.
     *
     * The shop has one store, so a product has a single balance. The
     * reserved figure stays at zero until the order desk arrives; the
     * split is kept so the ledger never has to be reshaped.
     */
    public function available(): int
    {
        return (int) $this->on_hand - (int) $this->reserved;
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
