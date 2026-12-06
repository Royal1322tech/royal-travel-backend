<?php
use Illuminate\Support\Facades\Route;
Route::post('admin/bookings/{id}/cancellation-policy/refresh',[\App\Http\Controllers\Admin\BookingCancellationController::class,'refresh'])->whereUuid('id')->middleware(['auth','admin.permission:bookings.view','admin.permission:bookings.cancel','throttle:5,1']);

Route::post('admin/bookings/{id}/cancellations/{cancellation}/decision', [\App\Http\Controllers\Admin\BookingCancellationController::class, 'decide'])
    ->whereUuid(['id', 'cancellation'])
    ->middleware(['auth', 'admin.permission:bookings.view', 'admin.permission:bookings.cancel'])
    ->name('admin.bookings.cancellation.decide');

Route::post('admin/bookings/{id}/cancellations/{cancellation}/refund', [\App\Http\Controllers\Admin\BookingCancellationController::class, 'refund'])
    ->whereUuid(['id', 'cancellation'])
    ->middleware(['auth', 'admin.permission:account_review.view', 'admin.permission:account_review.finance'])
    ->name('admin.bookings.cancellation.refund');
