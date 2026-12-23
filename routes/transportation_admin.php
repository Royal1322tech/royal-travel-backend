<?php

use App\Http\Controllers\Admin\TransportationController as T;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/transportation')->name('admin.transportation.')
    ->middleware(['auth','admin.permission:transportation.view'])->group(function () {
        Route::get('/', [T::class,'dashboard'])->name('dashboard');
        Route::get('/applications', [T::class,'applications'])->name('applications.index');
        Route::get('/applications/create', [T::class,'create'])->middleware('admin.permission:transportation.manage')->name('applications.create');
        Route::get('/applications/{application}', [T::class,'show'])->whereUuid('application')->name('applications.show');
        Route::get('/owners', [T::class,'owners'])->name('owners.index');
        Route::get('/agencies', [T::class,'agencies'])->name('agencies.index');
        Route::get('/vehicles', [T::class,'vehicles'])->name('vehicles.index');
        Route::get('/drivers', [T::class,'drivers'])->name('drivers.index');
        Route::get('/documents', [T::class,'documents'])->name('documents.index');
        Route::get('/inspections', [T::class,'inspections'])->name('inspections.index');
        Route::get('/assignments', [T::class,'assignments'])->name('assignments.index');
        Route::get('/settings', [T::class,'settings'])->middleware('admin.permission:transportation.settings.manage')->name('settings');
        Route::get('/applications/{application}/documents/{document}', [T::class,'download'])
            ->whereUuid(['application','document'])->middleware('admin.permission:transportation.documents.verify')->name('documents.download');

        Route::middleware(['admin.permission:transportation.manage','throttle:60,1'])->group(function () {
            Route::post('/applications', [T::class,'store'])->name('applications.store');
            Route::post('/applications/addition', [T::class,'additionFromDirectory'])->name('applications.addition-directory');
            Route::post('/providers/{provider}/applications', [T::class,'addition'])->whereUuid('provider')->name('applications.addition');
            Route::get('/applications/{application}/partner/edit', [T::class,'editPartner'])->whereUuid('application')->name('partner.edit');
            Route::put('/applications/{application}/partner', [T::class,'updatePartner'])->whereUuid('application')->name('partner.update');
            Route::get('/applications/{application}/vehicles/create', [T::class,'createVehicle'])->whereUuid('application')->name('vehicles.create');
            Route::post('/applications/{application}/vehicles', [T::class,'storeVehicle'])->whereUuid('application')->name('vehicles.store');
            Route::get('/applications/{application}/vehicles/{vehicle}/edit', [T::class,'editVehicle'])->whereUuid(['application','vehicle'])->name('vehicles.edit');
            Route::put('/applications/{application}/vehicles/{vehicle}', [T::class,'updateVehicle'])->whereUuid(['application','vehicle'])->name('vehicles.update');
            Route::get('/applications/{application}/drivers/create', [T::class,'createDriver'])->whereUuid('application')->name('drivers.create');
            Route::post('/applications/{application}/drivers', [T::class,'storeDriver'])->whereUuid('application')->name('drivers.store');
            Route::get('/applications/{application}/drivers/{driver}/edit', [T::class,'editDriver'])->whereUuid(['application','driver'])->name('drivers.edit');
            Route::put('/applications/{application}/drivers/{driver}', [T::class,'updateDriver'])->whereUuid(['application','driver'])->name('drivers.update');
            Route::post('/applications/{application}/documents', [T::class,'upload'])->whereUuid('application')->name('documents.store');
            Route::post('/applications/{application}/assignments', [T::class,'assign'])->whereUuid('application')->name('assignments.store');
            Route::post('/applications/{application}/submit', [T::class,'submit'])->whereUuid('application')->name('applications.submit');
        });
        Route::middleware(['admin.permission:transportation.manage','admin.permission:transportation.bank.manage','throttle:30,1'])
            ->post('/applications/{application}/bank', [T::class,'bank'])->whereUuid('application')->name('bank.store');
        Route::post('/applications/{application}/bank/{bank}/review', [T::class,'reviewBank'])
            ->whereUuid(['application','bank'])->middleware(['admin.permission:transportation.bank.manage','admin.permission:transportation.review','throttle:30,1'])->name('bank.review');
        Route::middleware(['admin.permission:transportation.review','throttle:60,1'])->group(function () {
            Route::post('/applications/{application}/review', [T::class,'review'])->whereUuid('application')->name('applications.review');
            Route::post('/applications/{application}/request-update', [T::class,'requestUpdate'])->whereUuid('application')->name('applications.request-update');
            Route::post('/applications/{application}/inspections', [T::class,'schedule'])->whereUuid('application')->name('inspections.schedule');
            Route::post('/applications/{application}/inspections/{inspection}', [T::class,'inspectionResult'])->whereUuid(['application','inspection'])->name('inspections.result');
            Route::post('/applications/{application}/ready', [T::class,'ready'])->whereUuid('application')->name('applications.ready');
            Route::post('/applications/{application}/notes', [T::class,'note'])->whereUuid('application')->name('applications.note');
        });
        Route::post('/applications/{application}/documents/{document}/review', [T::class,'verify'])
            ->whereUuid(['application','document'])->middleware(['admin.permission:transportation.documents.verify','throttle:60,1'])->name('documents.review');
        Route::post('/applications/{application}/approve', [T::class,'approve'])
            ->whereUuid('application')->middleware(['admin.permission:transportation.approve','throttle:20,1'])->name('applications.approve');
        Route::post('/applications/{application}/reject', [T::class,'reject'])
            ->whereUuid('application')->middleware(['admin.permission:transportation.approve','throttle:20,1'])->name('applications.reject');
        Route::post('/settings/policy', [T::class,'policy'])->middleware(['admin.permission:transportation.settings.manage','throttle:10,1'])->name('settings.policy');
    });
