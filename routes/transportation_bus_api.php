<?php
use App\Http\Controllers\Api\V1\B2B\Transportation\BusController as C;
use App\Http\Middleware\EnsureTransportationBusEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('b2b/transportation/bus')->name('api.v1.b2b.transportation.bus.')
    ->middleware(['auth:sanctum',EnsureTransportationBusEnabled::class])->group(function() {
        Route::middleware(['b2b.api.permission:bookings.view','throttle:60,1,bus-read:'])->group(function() {
            Route::get('/options',[C::class,'options'])->name('options');
            Route::get('/requests',[C::class,'index'])->name('requests.index');
            Route::get('/requests/{id}',[C::class,'show'])->whereUuid('id')->name('requests.show');
            Route::get('/requests/{id}/quotations',[C::class,'quotes'])->whereUuid('id')->name('requests.quotations');
            Route::get('/requests/{id}/voucher',[C::class,'voucher'])->whereUuid('id')->name('requests.voucher');
            Route::get('/requests/{id}/payment-options',[C::class,'paymentOptions'])->whereUuid('id')->name('requests.payment-options');
        });
        Route::middleware(['b2b.api.permission:bookings.create','throttle:10,1,bus-write:'])->group(function() {
            Route::post('/charter/search',[C::class,'charterSearch'])->name('charter.search');
            Route::post('/seat/search',[C::class,'seatSearch'])->name('seat.search');
            Route::post('/charter/requests',[C::class,'charter'])->name('charter.store');
            Route::post('/seat/requests',[C::class,'seat'])->name('seat.store');
            Route::post('/quotations/{quote}/accept',[C::class,'accept'])->whereUuid('quote')->name('quotations.accept');
            Route::post('/quotations/{quote}/reject',[C::class,'reject'])->whereUuid('quote')->name('quotations.reject');
            Route::post('/requests/{id}/pay',[C::class,'pay'])->whereUuid('id')->name('requests.pay');
            Route::post('/requests/{id}/bank-transfer',[C::class,'bank'])->whereUuid('id')->name('requests.bank-transfer');
            Route::post('/requests/{id}/cancel',[C::class,'cancel'])->whereUuid('id')->name('requests.cancel');
        });
    });
