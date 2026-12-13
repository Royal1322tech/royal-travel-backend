<?php

use App\Http\Controllers\Offline\BookingController;
use App\Http\Controllers\Offline\CatalogController;
use Illuminate\Support\Facades\Route;

Route::prefix('b2b')->middleware(['auth:sanctum', 'b2b.api.permission:hotels.view', 'throttle:30,1'])->group(function () {
    Route::get('/offline-properties/{property}/offers', [CatalogController::class, 'offers'])->whereUuid('property');
    Route::get('/offline-photos/{photo}', [CatalogController::class, 'photo'])->whereUuid('photo');
});
Route::post('b2b/offline-quotes', [CatalogController::class, 'quote'])
    ->middleware(['auth:sanctum', 'b2b.api.permission:bookings.create', 'throttle:20,1']);
Route::post('b2b/offline-bookings', [BookingController::class, 'submit'])
    ->middleware(['auth:sanctum', 'b2b.api.permission:bookings.create', 'throttle:10,1']);
Route::get('b2b/offline-bookings/{booking}', [BookingController::class, 'status'])
    ->whereUuid('booking')->middleware(['auth:sanctum', 'b2b.api.permission:bookings.view', 'throttle:30,1']);
