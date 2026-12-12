<?php

use App\Http\Controllers\Admin\BankAccountController;
use App\Http\Controllers\Admin\WalletTopupController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/wallet-topups')->name('admin.wallet-topups.')
    ->middleware(['auth', 'admin.permission:wallet_topups.view'])->group(function () {
        Route::get('/', [WalletTopupController::class, 'index'])->name('index');
        Route::get('/{id}/receipt', [WalletTopupController::class, 'receipt'])->whereUuid('id')->name('receipt');
        Route::get('/{id}', [WalletTopupController::class, 'show'])->whereUuid('id')->name('show');
        Route::post('/{id}/review', [WalletTopupController::class, 'review'])->whereUuid('id')
            ->middleware(['admin.permission:wallet_topups.manage', 'throttle:10,1'])->name('review');
    });
Route::prefix('admin/bank-accounts')->name('admin.bank-accounts.')
    ->middleware(['auth', 'admin.permission:bank_accounts.manage'])->group(function () {
        Route::get('/', [BankAccountController::class, 'index'])->name('index');
        Route::post('/{id?}', [BankAccountController::class, 'save'])->whereNumber('id')->name('save');
    });
