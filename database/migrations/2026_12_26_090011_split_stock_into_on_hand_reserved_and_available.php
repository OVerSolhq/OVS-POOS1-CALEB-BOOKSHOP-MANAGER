<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Split the single stock balance into the three quantities the workflow
     * models ask for: on hand, reserved and available.
     *
     * A hold now moves the reserved figure instead of the physical count, so
     * the shelf still shows what the manager can actually see.
     */
    public function up(): void
    {
        Schema::table('stock_levels', function (Blueprint $table) {
            $table->renameColumn('quantity', 'on_hand');
        });

        Schema::table('stock_levels', function (Blueprint $table) {
            $table->integer('reserved')->default(0);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->renameColumn('quantity', 'on_hand_delta');
            $table->renameColumn('balance_after', 'on_hand_after');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->integer('reserved_delta')->default(0);
            $table->integer('reserved_after')->default(0);
        });

        $this->insertConsumptions();
        $this->rebuildLedger();
    }

    /**
     * Put the ledger back the way it was.
     */
    public function down(): void
    {
        $this->restoreLegacyLedger();

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn(['reserved_delta', 'reserved_after']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->renameColumn('on_hand_delta', 'quantity');
            $table->renameColumn('on_hand_after', 'balance_after');
        });

        Schema::table('stock_levels', function (Blueprint $table) {
            $table->dropColumn('reserved');
        });

        Schema::table('stock_levels', function (Blueprint $table) {
            $table->renameColumn('on_hand', 'quantity');
        });
    }

    /**
     * Older sales took their copies out of the balance without ever writing
     * a movement of their own. Give those holds the entry they are owed.
     */
    protected function insertConsumptions(): void
    {
        $reservations = DB::table('reservations')
            ->whereIn('status', ['fulfilled', 'refunded'])
            ->whereNotNull('sale_id')
            ->get();

        foreach ($reservations as $reservation) {
            $item = DB::table('sale_items')
                ->where('sale_id', $reservation->sale_id)
                ->where('product_id', $reservation->product_id)
                ->first();

            if ($item === null) {
                continue;
            }

            $written = DB::table('stock_movements')
                ->where('type', 'sale')
                ->where('reference_type', 'App\\Models\\Sale')
                ->where('reference_id', $reservation->sale_id)
                ->where('product_id', $reservation->product_id)
                ->exists();

            if ($written) {
                continue;
            }

            $sale = DB::table('sales')->where('id', $reservation->sale_id)->first();

            DB::table('stock_movements')->insert([
                'product_id' => $reservation->product_id,
                'location_id' => $reservation->location_id,
                'type' => 'sale',
                'on_hand_delta' => -1 * (int) $item->quantity,
                'on_hand_after' => 0,
                'reserved_delta' => -1 * (int) $item->quantity,
                'reserved_after' => 0,
                'reference_type' => 'App\\Models\\Sale',
                'reference_id' => $reservation->sale_id,
                'note' => 'The hold was handed over with the sale.',
                'user_id' => $sale->user_id ?? null,
                'created_at' => $sale->completed_at ?? now(),
            ]);
        }
    }

    /**
     * Walk the ledger in order and work out what it says now.
     */
    protected function rebuildLedger(): void
    {
        $running = [];

        DB::table('stock_movements')
            ->orderBy('created_at')
            ->orderBy('id')
            ->chunk(500, function ($movements) use (&$running): void {
                foreach ($movements as $movement) {
                    $key = $movement->product_id.'|'.$movement->location_id;

                    $onHand = $running[$key]['on_hand'] ?? 0;
                    $reserved = $running[$key]['reserved'] ?? 0;

                    $onHandDelta = 0;
                    $reservedDelta = 0;

                    switch ($movement->type) {
                        case 'receipt':
                            $onHandDelta = abs((int) $movement->on_hand_delta);
                            break;
                        case 'adjustment':
                        case 'sale_return':
                            $onHandDelta = (int) $movement->on_hand_delta;
                            break;
                        case 'sale':
                            $onHandDelta = (int) $movement->on_hand_delta;
                            $reservedDelta = (int) $movement->reserved_delta;
                            break;
                        case 'reservation_hold':
                            $reservedDelta = abs((int) $movement->on_hand_delta);
                            break;
                        case 'reservation_release':
                            $reservedDelta = -1 * abs((int) $movement->on_hand_delta);
                            break;
                        default:
                            $onHandDelta = (int) $movement->on_hand_delta;
                            $reservedDelta = (int) $movement->reserved_delta;
                    }

                    $onHand += $onHandDelta;
                    $reserved += $reservedDelta;

                    $running[$key] = ['on_hand' => $onHand, 'reserved' => $reserved];

                    DB::table('stock_movements')->where('id', $movement->id)->update([
                        'on_hand_delta' => $onHandDelta,
                        'on_hand_after' => $onHand,
                        'reserved_delta' => $reservedDelta,
                        'reserved_after' => $reserved,
                    ]);
                }
            });

        foreach ($running as $key => $values) {
            [$productId, $locationId] = explode('|', $key);

            DB::table('stock_levels')
                ->where('product_id', (int) $productId)
                ->where('location_id', (int) $locationId)
                ->update([
                    'on_hand' => $values['on_hand'],
                    'reserved' => $values['reserved'],
                ]);
        }
    }

    /**
     * Fold the two dimensions back into the single balance they came from.
     */
    protected function restoreLegacyLedger(): void
    {
        $running = [];

        DB::table('stock_movements')
            ->orderBy('created_at')
            ->orderBy('id')
            ->chunk(500, function ($movements) use (&$running): void {
                foreach ($movements as $movement) {
                    $key = $movement->product_id.'|'.$movement->location_id;

                    $quantity = (int) $movement->on_hand_delta - (int) $movement->reserved_delta;
                    $running[$key] = ($running[$key] ?? 0) + $quantity;

                    DB::table('stock_movements')->where('id', $movement->id)->update([
                        'on_hand_delta' => $quantity,
                        'on_hand_after' => $running[$key],
                    ]);
                }
            });

        foreach ($running as $key => $balance) {
            [$productId, $locationId] = explode('|', $key);

            DB::table('stock_levels')
                ->where('product_id', (int) $productId)
                ->where('location_id', (int) $locationId)
                ->update(['on_hand' => $balance]);
        }
    }
};
