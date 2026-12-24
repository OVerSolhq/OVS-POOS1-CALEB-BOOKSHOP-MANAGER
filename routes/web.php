<?php

use App\Livewire\Catalogue\Categories;
use App\Livewire\Catalogue\Products;
use App\Livewire\Dashboard;
use App\Livewire\Inventory\Movements;
use App\Livewire\Inventory\Stock;
use App\Livewire\Reservations\Index;
use App\Livewire\Sales\Index as SalesIndex;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::livewire('/counter', 'counter')->name('counter');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/dashboard', Dashboard::class)->name('dashboard');

    Route::livewire('/audit-logs', 'audit.index')
        ->middleware('can:viewAny,App\Models\AuditLog')
        ->name('audit-logs.index');

    Route::livewire('/users', 'users.index')
        ->middleware('can:viewAny,App\Models\User')
        ->name('users.index');

    Route::livewire('/catalogue/products', Products::class)
        ->middleware('can:viewAny,App\Models\Product')
        ->name('catalogue.products.index');

    Route::livewire('/catalogue/categories', Categories::class)
        ->middleware('can:viewAny,App\Models\Category')
        ->name('catalogue.categories.index');

    Route::livewire('/inventory/stock', Stock::class)
        ->middleware('can:viewAny,App\Models\StockMovement')
        ->name('inventory.stock.index');

    Route::livewire('/inventory/movements', Movements::class)
        ->middleware('can:viewMovements,App\Models\StockMovement')
        ->name('inventory.movements.index');

    Route::livewire('/reservations', Index::class)
        ->middleware('can:viewAny,App\Models\Reservation')
        ->name('reservations.index');

    Route::livewire('/sales', SalesIndex::class)
        ->middleware('can:viewAny,App\Models\Sale')
        ->name('sales.index');
});

Route::get('/rbac-test', function () {
    return 'Permission granted!';
})->middleware(['auth', 'permission:products.create']);

require __DIR__.'/settings.php';
