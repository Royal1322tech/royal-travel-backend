<?php

use App\Http\Controllers\Api\V1\B2B\Transportation\CommercialController as C;
use App\Http\Middleware\EnsureTransportationCommercialEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('b2b/transportation')->name('api.v1.b2b.transportation.')
    ->middleware(['auth:sanctum',EnsureTransportationCommercialEnabled::class])->group(function () {
    Route::middleware(['b2b.api.permission:bookings.view','throttle:60,1,transport-commercial-read:'])->group(function () {
        Route::get('/options',[C::class,'options'])->name('options');
        Route::get('/rental-packages',[C::class,'packages'])->name('rental-packages');
        Route::get('/vehicle-categories',[C::class,'categories'])->name('vehicle-categories');
        Route::get('/requests',[C::class,'index'])->name('requests.index');
        Route::get('/requests/{request}',[C::class,'show'])->whereUuid('request')->name('requests.show');
        Route::get('/requests/{request}/quotations',[C::class,'quotations'])->whereUuid('request')->name('quotations.index');
    });
    Route::middleware(['b2b.api.permission:bookings.create','throttle:10,1,transport-commercial-write:'])->group(function () {
        Route::post('/search',[C::class,'search'])->name('search');
        Route::post('/route-estimate',[C::class,'routeEstimate'])->name('route-estimate');
        Route::post('/requests',[C::class,'store'])->name('requests.store');
        Route::post('/quotations/{quote}/accept',[C::class,'accept'])->whereUuid('quote')->name('quotations.accept');
        Route::post('/quotations/{quote}/reject',[C::class,'reject'])->whereUuid('quote')->name('quotations.reject');
    });
});
