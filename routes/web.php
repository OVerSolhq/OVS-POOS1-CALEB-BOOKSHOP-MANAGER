<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');


Route::livewire('/counter', 'counter')->name('counter');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::livewire('/audit-logs', 'audit.index')
        ->middleware('can:viewAny,App\Models\AuditLog')
        ->name('audit-logs.index');

    Route::livewire('/users', 'users.index')
    ->middleware('can:viewAny,App\Models\User')
    ->name('users.index');
});

Route::get('/rbac-test', function () {
    return 'Permission granted!';
})->middleware(['auth', 'permission:products.create']);

require __DIR__.'/settings.php';