<?php

use App\Http\Controllers\Api\V1\Transportation\WebsiteOnboardingController as T;
use App\Http\Middleware\EnsureTransportationWebsiteEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('transportation')->name('api.v1.transportation.')
    ->middleware(EnsureTransportationWebsiteEnabled::class)->group(function () {
        Route::get('/options', [T::class, 'options'])->middleware('throttle:60,1,transport-options:')->name('options');
        Route::post('/applications', [T::class, 'store'])->middleware('throttle:5,60,transport-create:')->name('applications.store');

        Route::prefix('applications/{application}')->where(['application' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'])
            ->middleware('throttle:120,1,transport-application:')->group(function () {
                Route::get('/', [T::class, 'show'])->name('applications.show');
                Route::put('/partner', [T::class, 'updatePartner'])->name('partner.update');
                Route::post('/vehicles', [T::class, 'storeVehicle'])->name('vehicles.store');
                Route::put('/vehicles/{vehicle}', [T::class, 'updateVehicle'])->whereUuid('vehicle')->name('vehicles.update');
                Route::post('/drivers', [T::class, 'storeDriver'])->name('drivers.store');
                Route::put('/drivers/{driver}', [T::class, 'updateDriver'])->whereUuid('driver')->name('drivers.update');
                Route::post('/documents', [T::class, 'upload'])->middleware('throttle:20,1,transport-upload:')->name('documents.store');
                Route::post('/assignments', [T::class, 'assign'])->name('assignments.store');
                Route::delete('/assignments/{assignment}', [T::class, 'removeAssignment'])->whereUuid('assignment')->name('assignments.remove');
                Route::post('/submit', [T::class, 'submit'])->name('applications.submit');
            });
    });
