<?php

use App\Http\Controllers\Api\V1\B2B\BankTransferController;
use Illuminate\Support\Facades\Route;

Route::prefix('b2b/wallet-topups')
    ->middleware(['auth:sanctum', 'b2b.api.permission:bookings.create', 'throttle:20,1'])->group(function () {
        Route::get('/bank-accounts', [BankTransferController::class, 'banks']);
        Route::post('/instructions', [BankTransferController::class, 'create']);
        Route::post('/{id}/submit', [BankTransferController::class, 'submit'])->whereUuid('id');
        Route::get('/{id}/receipt', [BankTransferController::class, 'receipt'])->whereUuid('id');
        Route::get('/{id}', [BankTransferController::class, 'show'])->whereUuid('id');
    });
