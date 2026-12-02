<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\BookingMutationController;
Route::prefix('admin/bookings')->name('admin.bookings.')->middleware(['auth','admin.permission:bookings.view','admin.permission:bookings.manage','throttle:10,1,admin-booking-mutation:'])->group(function(){
    Route::get('/{id}/edit',[BookingMutationController::class,'edit'])->whereUuid('id')->name('edit');
    Route::patch('/{id}',[BookingMutationController::class,'update'])->whereUuid('id')->name('update');
    Route::delete('/{id}',[BookingMutationController::class,'destroy'])->whereUuid('id')->name('destroy');
});
