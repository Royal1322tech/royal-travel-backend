<?php
use App\Http\Controllers\Admin\TransportationCommercialController as C;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/transportation')->name('admin.transportation.commercial.')->middleware(['auth','admin.permission:transportation.commercial.view'])->group(function () {
    foreach (['chauffeur'=>['chauffeur-service','chauffeur'],'rental'=>['book-your-car','book_your_car']] as $name=>[$path,$service]) {
        Route::get($path,[C::class,'index'])->defaults('service',$service)->name($name.'.index');
        Route::get($path.'/{id}',[C::class,'show'])->defaults('service',$service)->whereUuid('id')->name($name.'.show');
        Route::post($path.'/{id}/items/{item}/quote',[C::class,'quote'])->defaults('service',$service)->whereUuid(['id','item'])->middleware('admin.permission:transportation.commercial.manage')->name($name.'.quote');
        Route::post($path.'/{id}/items/{item}/unavailable',[C::class,'unavailable'])->defaults('service',$service)->whereUuid(['id','item'])->middleware('admin.permission:transportation.commercial.manage')->name($name.'.unavailable');
    }
    Route::middleware('admin.permission:transportation.commercial.settings')->group(function () {
        Route::get('rental-packages',[C::class,'packages'])->name('packages');
        Route::post('rental-packages',[C::class,'savePackage'])->name('packages.store');
        Route::put('rental-packages/{id}',[C::class,'savePackage'])->whereUuid('id')->name('packages.update');
        Route::get('commercial-settings',[C::class,'settings'])->name('settings');
        Route::post('commercial-settings',[C::class,'saveSettings'])->name('settings.save');
        Route::post('commercial-settings/rates',[C::class,'rate'])->name('rates.save');
    });
    Route::middleware('admin.permission:transportation.commercial.manage')->group(function () {
        Route::get('availability-calendar',[C::class,'availability'])->name('availability');
        Route::post('availability-calendar',[C::class,'block'])->name('availability.block');
        Route::post('availability-calendar/{block}/release',[C::class,'release'])->whereUuid('block')->name('availability.release');
    });
});
