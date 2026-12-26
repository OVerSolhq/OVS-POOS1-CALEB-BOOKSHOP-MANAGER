<?php

namespace Tests\Feature\Integrity;

use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Sale;
use App\Services\InventoryService;
use App\Services\SalesService;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The row locks the sales engine relies on, seen working for real.
 *
 * These tests need two live connections to the same PostgreSQL database, so
 * they are opt-in and must be run on their own, never as part of the suite:
 *
 *   $env:CONCURRENCY_TESTS='1'; php artisan test tests/Feature/Integrity/PostgresConcurrencyTest.php
 *
 * They write to the database named in the .env file and remove everything
 * they create.
 */
class PostgresConcurrencyTest extends TestCase
{
    protected int $auditFloor = 0;

    protected function setUp(): void
    {
        parent::setUp();

        if (! env('CONCURRENCY_TESTS', false)) {
            $this->markTestSkipped('Set CONCURRENCY_TESTS=1 to run the PostgreSQL concurrency tests.');
        }

        config([
            'database.connections.pgsql_concurrency' => $this->postgresConfig(),
            'database.default' => 'pgsql_concurrency',
        ]);

        DB::purge('pgsql_concurrency');

        try {
            DB::connection('pgsql_concurrency')->getPdo();
        } catch (\Throwable) {
            $this->markTestSkipped('This test needs a reachable PostgreSQL database.');
        }
    }

    public function test_a_second_connection_cannot_take_a_lock_the_first_one_is_holding(): void
    {
        [$product, $location] = $this->prepareStock(1);

        $primary = DB::connection('pgsql_concurrency');
        $racer = $this->racer();

        try {
            $primary->beginTransaction();
            $this->lockStockRow($product, $location, $primary);

            $racer->statement("SET lock_timeout = '500ms'");
            $racer->beginTransaction();

            $blocked = false;

            try {
                $this->lockStockRow($product, $location, $racer);
            } catch (QueryException) {
                $blocked = true;
            }

            $this->assertTrue($blocked, 'The second connection should have had to wait for the lock.');
        } finally {
            $this->release($primary);
            $this->release($racer);
            $this->cleanUp($product, $location);
        }
    }

    public function test_the_sale_waits_for_the_lock_instead_of_overselling(): void
    {
        [$product, $location] = $this->prepareStock(1);

        $primary = DB::connection('pgsql_concurrency');
        $racer = $this->racer();

        try {
            $racer->beginTransaction();
            $this->lockStockRow($product, $location, $racer);

            $primary->statement("SET lock_timeout = '2s'");

            $refused = false;

            try {
                app(SalesService::class)->record($location, [
                    ['product_id' => $product->id, 'quantity' => 1],
                ]);
            } catch (QueryException) {
                $refused = true;
            }

            $this->assertTrue($refused, 'The sale should have waited for the lock and then given up.');
            $this->assertSame(1, app(InventoryService::class)->available($product, $location));
            $this->assertSame(0, Sale::query()->where('location_id', $location->id)->count());
        } finally {
            $primary->statement('SET lock_timeout = default');
            $this->release($primary);
            $this->release($racer);
        }

        try {
            // With the lock released the very same sale goes through.
            $sale = app(SalesService::class)->record($location, [
                ['product_id' => $product->id, 'quantity' => 1],
            ]);

            $this->assertSame('completed', $sale->status);
            $this->assertSame(0, app(InventoryService::class)->available($product, $location));
        } finally {
            $this->cleanUp($product, $location);
        }
    }

    /**
     * The PostgreSQL settings, read straight from the .env file so the test
     * environment cannot point them somewhere else.
     *
     * @return array<string, mixed>
     */
    protected function postgresConfig(): array
    {
        $values = [];

        foreach (file(base_path('.env'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);

            $values[trim($key)] = trim(trim($value), "\"'");
        }

        return [
            'driver' => 'pgsql',
            'host' => $values['DB_HOST'] ?? '127.0.0.1',
            'port' => $values['DB_PORT'] ?? '5432',
            'database' => $values['DB_DATABASE'] ?? 'laravel',
            'username' => $values['DB_USERNAME'] ?? 'postgres',
            'password' => $values['DB_PASSWORD'] ?? '',
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => 'prefer',
        ];
    }

    /**
     * A second connection to the same database.
     */
    protected function racer(): Connection
    {
        config(['database.connections.pgsql_racer' => $this->postgresConfig()]);

        DB::purge('pgsql_racer');

        return DB::connection('pgsql_racer');
    }

    /**
     * Take the lock on the stock row, the way the sales engine does.
     */
    protected function lockStockRow(Product $product, Location $location, ?Connection $connection = null): void
    {
        ($connection ?? DB::connection())
            ->table('stock_levels')
            ->where('product_id', $product->id)
            ->where('location_id', $location->id)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Roll a connection back if it is still holding a transaction.
     */
    protected function release(Connection $connection): void
    {
        if ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }
    }

    /**
     * A title with a price and a known number of copies on the shelf.
     *
     * @return array{0: Product, 1: Location}
     */
    protected function prepareStock(int $quantity): array
    {
        $this->auditFloor = (int) (AuditLog::query()->max('id') ?? 0);

        $location = Location::factory()->create([
            'code' => 'RACE-'.Str::upper(Str::random(8)),
        ]);

        $product = Product::factory()->create([
            'sku' => 'RACE-'.Str::upper(Str::random(10)),
        ]);

        ProductPrice::factory()->create([
            'product_id' => $product->id,
            'amount' => 450000,
        ]);

        app(InventoryService::class)->receive($product, $location, $quantity);

        return [$product, $location];
    }

    /**
     * Remove everything the test created.
     */
    protected function cleanUp(Product $product, Location $location): void
    {
        $connection = DB::connection('pgsql_concurrency');
        $failures = [];

        $steps = [
            'sale_items' => fn () => $this->deleteSaleItems($connection, $location->id),
            'sales' => fn () => $connection->table('sales')->where('location_id', $location->id)->delete(),
            'reservations' => fn () => $connection->table('reservations')->where('location_id', $location->id)->delete(),
            'stock_movements' => fn () => $connection->table('stock_movements')->where('location_id', $location->id)->delete(),
            'stock_levels' => fn () => $connection->table('stock_levels')->where('location_id', $location->id)->delete(),
            'product_prices' => fn () => $connection->table('product_prices')->where('product_id', $product->id)->delete(),
            'products' => fn () => $connection->table('products')->where('id', $product->id)->delete(),
            'locations' => fn () => $connection->table('locations')->where('id', $location->id)->delete(),
            'audit_logs' => fn () => $connection->table('audit_logs')->where('id', '>', $this->auditFloor)->delete(),
        ];

        foreach ($steps as $name => $step) {
            try {
                $step();
            } catch (\Throwable $exception) {
                $failures[] = $name.': '.$exception->getMessage();
            }
        }

        if ($failures !== []) {
            $this->fail('The test could not clean up after itself: '.implode(' | ', $failures));
        }
    }

    /**
     * Remove the lines of the sales this test made.
     */
    protected function deleteSaleItems(Connection $connection, int $locationId): int
    {
        $saleIds = $connection->table('sales')->where('location_id', $locationId)->pluck('id');

        if ($saleIds->isEmpty()) {
            return 0;
        }

        return $connection->table('sale_items')->whereIn('sale_id', $saleIds)->delete();
    }
}
