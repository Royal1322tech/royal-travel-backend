<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\B2B\Bookings\BookingInvoiceController;
Route::prefix('b2b/bookings/{booking}/invoice')->middleware(['auth:sanctum','b2b.api.permission:bookings.view','throttle:20,1'])->group(function(){
 Route::get('/',[BookingInvoiceController::class,'show'])->whereUuid('booking');
 Route::get('/download',[BookingInvoiceController::class,'download'])->whereUuid('booking');
});

Route::prefix('b2b/bookings/{booking}/voucher')->middleware(['auth:sanctum','b2b.api.permission:bookings.view','throttle:20,1'])->group(function () {
    Route::get('/', [BookingInvoiceController::class, 'voucher'])->whereUuid('booking')->name('b2b.voucher.show');
    Route::get('/download', [BookingInvoiceController::class, 'voucher'])->whereUuid('booking')->name('b2b.voucher.download');
});
