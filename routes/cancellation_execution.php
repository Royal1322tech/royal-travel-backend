<?php
use Illuminate\Support\Facades\Route;
Route::post('admin/bookings/{id}/cancellation-policy/refresh',[\App\Http\Controllers\Admin\BookingCancellationController::class,'refresh'])->whereUuid('id')->middleware(['auth','admin.permission:bookings.view','admin.permission:bookings.cancel','throttle:5,1']);
