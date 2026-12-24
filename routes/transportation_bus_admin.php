<?php
use App\Http\Controllers\Admin\BusTransportationController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/transportation/bus')->name('admin.transportation.bus.')->middleware(['auth','admin.permission:transportation.bus.view'])->group(function() {
    Route::get('/charter',[C::class,'index'])->defaults('mode','charter')->name('charter');
    Route::get('/seat',[C::class,'index'])->defaults('mode','seat')->name('seat');
    Route::get('/requests/{id}',[C::class,'show'])->whereUuid('id')->name('requests.show');
    Route::get('/fleet',[C::class,'fleet'])->name('fleet');
    Route::get('/routes',[C::class,'routes'])->name('routes');
    Route::get('/departures',[C::class,'departures'])->name('departures');
    Route::get('/departures/{id}',[C::class,'departure'])->whereUuid('id')->name('departures.show');
    Route::get('/settings',[C::class,'settings'])->middleware('admin.permission:transportation.bus.settings')->name('settings');
    Route::middleware(['admin.permission:transportation.bus.manage','throttle:30,1,bus-admin:'])->group(function() {
        Route::post('/requests/{id}/quote',[C::class,'quote'])->whereUuid('id')->name('requests.quote');
        Route::post('/requests/{id}/complete',[C::class,'complete'])->whereUuid('id')->name('requests.complete');
        Route::post('/requests/{id}/decline',[C::class,'decline'])->whereUuid('id')->name('requests.decline');
        Route::post('/fleet/{vehicle}',[C::class,'saveFleet'])->whereUuid('vehicle')->name('fleet.save');
        Route::post('/routes',[C::class,'saveRoute'])->name('routes.store');
        Route::post('/departures',[C::class,'createDeparture'])->name('departures.store');
        Route::post('/departures/{id}/cancel',[C::class,'cancelDeparture'])->whereUuid('id')->name('departures.cancel');
    });
    Route::middleware(['admin.permission:transportation.bus.settings','throttle:30,1,bus-settings:'])->group(function() {
        Route::post('/settings',[C::class,'saveSettings'])->name('settings.save');
        Route::post('/packages',[C::class,'package'])->name('packages.store');
        Route::post('/packages/{id}',[C::class,'package'])->whereUuid('id')->name('packages.update');
        Route::post('/rates',[C::class,'rate'])->name('rates.save');
        Route::post('/departures/{id}/fare',[C::class,'fare'])->whereUuid('id')->name('departures.fare');
    });
    Route::post('/requests/{id}/cancellation',[C::class,'cancellation'])->whereUuid('id')->middleware(['admin.permission:transportation.bus.refund','throttle:10,1,bus-refund:'])->name('requests.cancellation');
});
