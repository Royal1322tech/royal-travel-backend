<?php

use App\Http\Controllers\Offline\BookingController;
use App\Http\Controllers\Offline\CatalogController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/offline-deals')->name('admin.offline.')->middleware(['auth', 'admin.permission:offline_deals.view'])->group(function () {
    Route::get('/', [CatalogController::class, 'admin'])->name('index');
    Route::get('/photos/{photo}', [CatalogController::class, 'adminPhoto'])->whereUuid('photo')->name('photo');
    foreach (['property', 'room', 'offer', 'calendar', 'upload'] as $action) {
        Route::post('/'.$action, [CatalogController::class, $action])->middleware(['admin.permission:offline_deals.manage', 'throttle:30,1'])->name($action);
    }
});
Route::prefix('admin/offline-bookings')->name('admin.offline-bookings.')
    ->middleware(['auth', 'admin.permission:bookings.view'])->group(function () {
        $c = BookingController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/{booking}', [$c, 'show'])->whereUuid('booking')->name('show');
        Route::post('/{booking}/decide', [$c, 'decide'])->whereUuid('booking')->middleware(['admin.permission:offline_bookings.manage', 'throttle:20,1'])->name('decide');
        Route::post('/{booking}/cancellation', [$c, 'cancellation'])->whereUuid('booking')->middleware(['admin.permission:offline_refunds.manage', 'throttle:20,1'])->name('cancellation');
        Route::post('/{booking}/release', [$c, 'release'])->whereUuid('booking')->middleware(['admin.permission:offline_bookings.manage', 'throttle:20,1'])->name('release');
        Route::post('/{booking}/restock', [$c, 'restock'])->whereUuid('booking')->middleware(['admin.permission:offline_inventory.restock', 'throttle:20,1'])->name('restock');
    });
