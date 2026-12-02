<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\BookingInvoiceController;
Route::prefix('admin/bookings/{id}/invoice')->middleware(['auth','admin.permission:account_review.view','admin.permission:account_review.finance','throttle:20,1'])->group(function(){
 Route::get('/',[BookingInvoiceController::class,'show'])->whereUuid('id')->name('admin.bookings.invoice.show');
 Route::get('/download',[BookingInvoiceController::class,'download'])->whereUuid('id')->name('admin.bookings.invoice.download');
});
