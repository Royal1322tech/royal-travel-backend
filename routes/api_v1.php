<?php

use Illuminate\Http\Request;
use App\Http\Controllers\Api\V1\B2B\LoyaltyWalletController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\B2B\Auth\B2BLoginController;
use App\Http\Controllers\Api\V1\B2B\Auth\B2BPasswordRecoveryController;
use App\Http\Controllers\Api\V1\B2B\Auth\CompanyRegistrationController;
use App\Http\Controllers\Api\V1\B2B\Auth\CompanyEmailVerificationController;
use App\Http\Controllers\Api\V1\B2B\B2BProfileController;
use App\Http\Controllers\Api\V1\B2B\Hotels\TopRatedController;
use App\Http\Controllers\Api\V1\B2B\Hotels\HotelSearchController as B2BHotelSearchController;
use App\Http\Controllers\Api\V1\B2C\Hotels\HotelSearchController as B2CHotelSearchController;
use App\Http\Controllers\Api\V1\B2B\Hotels\HotelRoomsApiController;
use App\Http\Controllers\Api\V1\B2B\Bookings\BookingDraftController;
use App\Http\Controllers\Api\V1\B2B\B2BNotificationController;
use App\Http\Controllers\Api\V1\B2B\B2BDeviceTokenController;

/*
|--------------------------------------------------------------------------
| Royal Travel API V1
|--------------------------------------------------------------------------
|
| Base URL: /api/v1
|
| B2B Authentication:
| POST /b2b/auth/register
| POST /b2b/auth/login
| POST /b2b/auth/verify-otp
| POST /b2b/auth/resend-verification-otp
| POST /b2b/auth/logout
|
| B2B Profile:
| GET   /b2b/me
| PATCH /b2b/me
|
| B2B Hotels:
| POST /b2b/hotels/search
| GET  /b2b/destinations
| POST /b2b/hotels/{hid}/rooms
| POST /b2b/hotels/rooms/select
| POST /b2b/hotels/rooms/prebook
|
| B2B Bookings:
| POST /b2b/bookings/draft
|
| B2C Hotels:
| POST /b2c/hotels/search
|
| Other:
| GET /topRated
| GET /foundation-check
|
*/

/*
|--------------------------------------------------------------------------
| Top Rated Hotels
|--------------------------------------------------------------------------
*/

Route::get('/topRated', [
    TopRatedController::class,
    'topRated',
])->name('topRated');

/*
|--------------------------------------------------------------------------
| B2B Authentication
|--------------------------------------------------------------------------
*/

Route::prefix('b2b/auth')
    ->name('api.v1.b2b.auth.')
    ->group(function (): void {

        Route::post('/register', [
            CompanyRegistrationController::class,
            'register',
        ])
            ->middleware('throttle:b2b-register')
            ->name('register');

        Route::post('/login', [
            B2BLoginController::class,
            'login',
        ])
            ->middleware('throttle:b2b-login')
            ->name('login');

        Route::post('/forgot-password', [B2BPasswordRecoveryController::class, 'forgot'])
            ->middleware('throttle:b2b-forgot-password')
            ->name('forgot-password');

        Route::post('/reset-password', [B2BPasswordRecoveryController::class, 'reset'])
            ->middleware('throttle:b2b-reset-password')
            ->name('reset-password');

        Route::post('/verify-otp', [
            CompanyEmailVerificationController::class,
            'verify',
        ])
            ->middleware('throttle:b2b-verify-otp')
            ->name('verify-email');

        Route::post('/resend-verification-otp', [
            CompanyEmailVerificationController::class,
            'resend',
        ])
            ->middleware('throttle:b2b-resend-otp')
            ->name('resend-verification-otp');

        Route::post('/logout', [
            B2BLoginController::class,
            'logout',
        ])
            ->middleware('auth:sanctum')
            ->name('logout');
    });

/*
|--------------------------------------------------------------------------
| B2B Authenticated Profile
|--------------------------------------------------------------------------
*/

Route::prefix('b2b')
    ->name('api.v1.b2b.')
    ->middleware('auth:sanctum')
    ->group(function (): void {

        Route::get('/me', [
            B2BProfileController::class,
            'me',
        ])->name('me');

        Route::patch('/me', [
            B2BProfileController::class,
            'update',
        ])->name('profile.update');
    });

/*
|--------------------------------------------------------------------------
| Foundation Health & Localization
|--------------------------------------------------------------------------
*/

Route::get('/foundation-check', function (Request $request) {
    $locale = $request->header('X-Locale', 'en');

    $locale = in_array($locale, ['ar', 'en'], true)
        ? $locale
        : 'en';

    return response()->json([
        'locale' => $locale,
        'direction' => $locale === 'ar' ? 'rtl' : 'ltr',
    ]);
})->name('api.v1.foundation-check');

/*
|--------------------------------------------------------------------------
| Hotel Search API - B2C
|--------------------------------------------------------------------------
*/

Route::post('/b2c/hotels/search', [
    B2CHotelSearchController::class,
    '__invoke',
])
    ->middleware('throttle:10,1')
    ->name('api.v1.b2c.hotels.search');

/*
|--------------------------------------------------------------------------
| Hotel Search API - B2B
|--------------------------------------------------------------------------
*/

Route::post('/b2b/hotels/search', [
    B2BHotelSearchController::class,
    '__invoke',
])
    ->middleware([
        'auth:sanctum',
        'b2b.api.permission:hotels.view',
        'throttle:20,1',
    ])
    ->name('api.v1.b2b.hotels.search');

/*
|--------------------------------------------------------------------------
| Destination Autocomplete - B2B
|--------------------------------------------------------------------------
| GET /api/v1/b2b/destinations?q=dub&language=en&limit=10
| Returns destination ids accepted by POST /b2b/hotels/search ("destination").
| Results are cached server-side; clients should still debounce keystrokes.
*/
Route::get('/b2b/destinations', \App\Http\Controllers\Api\V1\B2B\Hotels\DestinationController::class)
    ->middleware([
        'auth:sanctum',
        'b2b.api.permission:hotels.view',
        'throttle:30,1',
    ])
    ->name('api.v1.b2b.destinations.index');

/*
|--------------------------------------------------------------------------
| Hotel name search and area map - B2B
|--------------------------------------------------------------------------
| GET  /api/v1/b2b/hotels/suggest?q=&language=   local catalogue only, never the supplier
| GET  /api/v1/b2b/hotel-areas?city=             curated areas (sandbox-available only in the sandbox)
| POST /api/v1/b2b/hotels/map                    one serp/geo per request, coordinates from the catalogue
*/
Route::get('/b2b/hotels/suggest', [\App\Http\Controllers\Api\V1\B2B\Hotels\HotelMapSearchController::class, 'suggest'])
    ->middleware(['auth:sanctum', 'b2b.api.permission:hotels.view', 'throttle:60,1'])
    ->name('api.v1.b2b.hotels.suggest');

Route::get('/b2b/hotel-areas', [\App\Http\Controllers\Api\V1\B2B\Hotels\HotelMapSearchController::class, 'areas'])
    ->middleware(['auth:sanctum', 'b2b.api.permission:hotels.view', 'throttle:30,1'])
    ->name('api.v1.b2b.hotel-areas.index');

Route::get('/b2b/places/suggest', [\App\Http\Controllers\Api\V1\B2B\Hotels\PlaceSearchController::class, 'suggest'])
    ->middleware(['auth:sanctum', 'b2b.api.permission:hotels.view', 'throttle:30,1,b2b-places-suggest:'])
    ->name('api.v1.b2b.places.suggest');

Route::get('/b2b/places/details', [\App\Http\Controllers\Api\V1\B2B\Hotels\PlaceSearchController::class, 'details'])
    ->middleware(['auth:sanctum', 'b2b.api.permission:hotels.view', 'throttle:20,1,b2b-places-details:'])
    ->name('api.v1.b2b.places.details');

Route::post('/b2b/hotels/map', [\App\Http\Controllers\Api\V1\B2B\Hotels\HotelMapSearchController::class, 'map'])
    ->middleware(['auth:sanctum', 'b2b.api.permission:hotels.view', 'throttle:20,1'])
    ->name('api.v1.b2b.hotels.map');

/*
|--------------------------------------------------------------------------
| Hotel Rooms API - B2B
|--------------------------------------------------------------------------
*/

Route::prefix('b2b/hotels')
    ->name('api.v1.b2b.hotels.')
    ->middleware([
        'auth:sanctum',
        'b2b.api.permission:hotels.view',
        'throttle:20,1',
    ])
    ->group(function (): void {

        /*
        |--------------------------------------------------------------
        | Select Room
        |--------------------------------------------------------------
        */

        Route::post('/rooms/select', [
            HotelRoomsApiController::class,
            'select',
        ])->name('rooms.select');

        /*
        |--------------------------------------------------------------
        | Prebook Room
        |--------------------------------------------------------------
        */

        Route::post('/rooms/prebook', [
            HotelRoomsApiController::class,
            'prebook',
        ])->name('rooms.prebook');

        /*
        |--------------------------------------------------------------
        | Get Hotel Rooms
        |--------------------------------------------------------------
        */

        Route::post('/{hid}/rooms', [
            HotelRoomsApiController::class,
            'rooms',
        ])
            ->whereNumber('hid')
            ->name('rooms.index');
    });

/*
|--------------------------------------------------------------------------
| Booking Draft API - B2B
|--------------------------------------------------------------------------
|
| Creates a draft booking from a validated prebook review token.
| No payment or supplier booking confirmation occurs here.
|
*/

Route::prefix('b2b/bookings')
    ->name('api.v1.b2b.bookings.')
    ->middleware([
        'auth:sanctum',
        'b2b.api.permission:hotels.view',
        'throttle:20,1',
    ])
    ->group(function (): void {

        Route::post('/draft', [
            BookingDraftController::class,
            'store',
        ])->name('draft');
    });

/* Price reduction requests: B2B authenticated, tenant-scoped. */
Route::prefix('b2b/price-reduction-requests')
    ->name('api.v1.b2b.price-reduction.')
    ->middleware(['auth:sanctum','b2b.api.permission:hotels.view','throttle:10,1'])
    ->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Api\V1\B2B\Hotels\PriceReductionRequestController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Api\V1\B2B\Hotels\PriceReductionRequestController::class, 'store'])->name('store');
    });

// B2B company loyalty wallet: read-only, no redemption.
Route::get('/b2b/loyalty', [LoyaltyWalletController::class, 'index'])
    ->middleware(['auth:sanctum', 'b2b.api.permission:dashboard.view', 'throttle:20,1'])
    ->name('api.v1.b2b.loyalty.index');

// Read-only B2B financial account: authenticated and company-scoped inside controller.
Route::get('/b2b/finance', [\App\Http\Controllers\Api\V1\B2B\B2BFinanceController::class,'show'])
    ->middleware(['auth:sanctum','b2b.api.permission:payments.view','throttle:30,1'])->name('api.v1.b2b.finance.show');

// Customer directory. Company scope is resolved server-side, never from request input.
Route::prefix('b2b/customers')
    ->name('api.v1.b2b.customers.')
    ->middleware(['auth:sanctum', 'b2b.api.permission:hotels.view', 'throttle:20,1'])
    ->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Api\V1\B2B\Customers\CustomerController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Api\V1\B2B\Customers\CustomerController::class, 'store'])->name('store');
        Route::get('/{customer}', [\App\Http\Controllers\Api\V1\B2B\Customers\CustomerController::class, 'show'])->name('show');
    });

// Company bookings, read-only (drafts and later states). Company scope is resolved server-side.
Route::prefix('b2b/bookings')
    ->name('api.v1.b2b.bookings.read.')
    ->middleware(['auth:sanctum', 'b2b.api.permission:bookings.view', 'throttle:30,1'])
    ->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Api\V1\B2B\Bookings\BookingReadController::class, 'index'])->name('index');
        Route::get('/my-bookings', [\App\Http\Controllers\Api\V1\B2B\Bookings\BookingReadController::class, 'myBookings'])->name('my-bookings');
        Route::get('/my-incomplete', [\App\Http\Controllers\Api\V1\B2B\Bookings\BookingReadController::class, 'myIncomplete'])->name('my-incomplete');
        Route::get('/{booking}', [\App\Http\Controllers\Api\V1\B2B\Bookings\BookingReadController::class, 'show'])->name('show');
    });

Route::post('/b2b/bookings/{booking}/confirm', [\App\Http\Controllers\Api\V1\B2B\Bookings\BookingConfirmationController::class,'confirm'])
    ->middleware(['auth:sanctum','b2b.api.permission:bookings.create','throttle:5,1,b2b-booking-confirm:'])->name('api.v1.b2b.bookings.confirm');
Route::post('/b2b/bookings/{booking}/pay', [\App\Http\Controllers\Api\V1\B2B\Bookings\BookingConfirmationController::class,'pay'])
    ->whereUuid('booking')->middleware(['auth:sanctum','b2b.api.permission:bookings.create','throttle:5,1,b2b-booking-pay:'])->name('api.v1.b2b.bookings.pay');
Route::get('/b2b/bookings/{booking}/status', [\App\Http\Controllers\Api\V1\B2B\Bookings\BookingConfirmationController::class,'status'])
    ->middleware(['auth:sanctum','b2b.api.permission:bookings.view','throttle:30,1,b2b-booking-status:'])->name('api.v1.b2b.bookings.status');

// Booking support: employee-owned tickets only.
// Throttle prefixes give these routes their own counters: an unprefixed throttle key is
// shared by every throttled route for the same user, and stacked limits double-count.
Route::middleware(['auth:sanctum','b2b.api.permission:bookings.view','throttle:30,1,b2b-tickets:'])->group(function(){
 $c=\App\Http\Controllers\Api\V1\B2B\Bookings\SupportTicketController::class;
 Route::get('/b2b/tickets/categories',[$c,'categories']);
 Route::get('/b2b/tickets',[$c,'index']);
 Route::get('/b2b/tickets/{ticket}',[$c,'show'])->whereUuid('ticket');
 Route::get('/b2b/tickets/{ticket}/attachment',[$c,'attachment'])->whereUuid('ticket')->name('api.v1.b2b.tickets.attachment');
 Route::get('/b2b/bookings/{booking}/tickets',[$c,'forBooking'])->whereUuid('booking');
 Route::post('/b2b/bookings/{booking}/tickets',[$c,'store'])->whereUuid('booking')->middleware('throttle:5,1,b2b-ticket-create:');
 Route::post('/b2b/tickets/{ticket}/messages',[$c,'reply'])->whereUuid('ticket')->middleware('throttle:10,1,b2b-ticket-reply:');
});


/* Group Quotation Requests - B2B: authenticated, company and user scoped. */
Route::prefix('b2b/group-quotations')
    ->name('api.v1.b2b.group-quotations.')
    ->middleware([
        'auth:sanctum',
        'b2b.api.permission:bookings.create',
        'throttle:20,1,b2b-group-quotations:',
    ])
    ->group(function (): void {
        Route::post('/', [\App\Http\Controllers\Api\V1\B2B\GroupQuotationController::class, 'store'])->name('store');
        Route::get('/', [\App\Http\Controllers\Api\V1\B2B\GroupQuotationController::class, 'index'])->name('index');
        Route::get('/{id}', [\App\Http\Controllers\Api\V1\B2B\GroupQuotationController::class, 'show'])->whereUuid('id')->name('show');
    });


Route::prefix('b2b/bookings/{booking}')->middleware(['auth:sanctum','b2b.api.permission:bookings.view','throttle:20,1,royal-cancel:'])->group(function(){
 $c=\App\Http\Controllers\Api\V1\B2B\Bookings\BookingCancellationController::class;
 Route::get('/cancellation-policy',[$c,'policy'])->whereUuid('booking');
 Route::post('/cancellation-preview',[$c,'preview'])->whereUuid('booking');
 Route::get('/cancellation-status',[$c,'status'])->whereUuid('booking');
 Route::post('/cancel',[$c,'store'])->whereUuid('booking')->middleware('b2b.api.permission:bookings.cancel');
});


require __DIR__.'/invoice_api.php';

Route::post('contact-enquiries', [\App\Http\Controllers\Api\V1\ContactEnquiryController::class, 'store'])
    ->middleware('throttle:contact-enquiries')->name('api.v1.contact-enquiries.store');


/*
|--------------------------------------------------------------------------
| B2B Website & Application Notifications
|--------------------------------------------------------------------------
*/

Route::prefix('b2b/notifications')
    ->name('api.v1.b2b.notifications.')
    ->middleware('auth:sanctum')
    ->group(function (): void {
        Route::get('/', [B2BNotificationController::class, 'index'])
            ->name('index');

        Route::get('/unread-count', [B2BNotificationController::class, 'unreadCount'])
            ->name('unread-count');

        Route::patch('/read-all', [B2BNotificationController::class, 'markAllAsRead'])
            ->name('read-all');

        Route::patch('/{id}/read', [B2BNotificationController::class, 'markAsRead'])
            ->whereUuid('id')
            ->name('read');

        Route::delete('/{id}', [B2BNotificationController::class, 'destroy'])
            ->whereUuid('id')
            ->name('destroy');
    });


Route::prefix('b2b/favorites/hotels')->name('api.v1.b2b.favorites.hotels.')
    ->middleware(['auth:sanctum','b2b.api.permission:hotels.view','throttle:60,1'])
    ->group(function () {
        $controller = \App\Http\Controllers\Api\V1\B2B\Hotels\HotelFavoriteController::class;
        Route::get('/', [$controller,'index'])->name('index');
        Route::post('/', [$controller,'store'])->name('store');
        Route::get('/check', [$controller,'check'])->name('check');
        Route::delete('/{hid}', [$controller,'destroy'])->whereNumber('hid')->name('destroy');
    });

    Route::prefix('b2b/notifications')
    ->middleware(['auth:sanctum', 'throttle:30,1'])
    ->group(function () {

        Route::post('/device-tokens', [
            B2BDeviceTokenController::class,
            'store'
        ])->name('b2b.notifications.device-tokens.store');

        Route::delete('/device-tokens/{deviceId}', [
            B2BDeviceTokenController::class,
            'destroy'
        ])->whereUuid('deviceId')
          ->name('b2b.notifications.device-tokens.destroy');
    });


    require __DIR__.'/bank_topup_api.php';

require __DIR__.'/offline.php';

require __DIR__.'/transportation_api.php';

Route::prefix('b2b')->middleware(['auth:sanctum', 'b2b.api.permission:bookings.view', 'throttle:30,1,b2b-amendments:'])->group(function () {
    $controller = \App\Http\Controllers\Api\V1\B2B\Bookings\BookingAmendmentController::class;
    Route::get('/amendments', [$controller, 'index']);
    Route::get('/bookings/{booking}/amendments', [$controller, 'index'])->whereUuid('booking');
    Route::post('/bookings/{booking}/amendments', [$controller, 'store'])->whereUuid('booking');
    Route::get('/amendments/{amendment}', [$controller, 'show'])->whereUuid('amendment');
    Route::post('/amendments/{amendment}/actions', [$controller, 'action'])->whereUuid('amendment');
});

require __DIR__.'/transportation_commercial_api.php';

require __DIR__.'/transportation_bus_api.php';
