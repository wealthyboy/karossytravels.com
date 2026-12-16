<?php

use App\Http\Controllers\Api\V1\AnalyticsEventController;
use App\Http\Controllers\Api\V1\AppBootstrapController;
use App\Http\Controllers\Api\V1\BookingLookupController;
use App\Http\Controllers\Api\V1\FlightOfferController;
use App\Http\Controllers\Api\V1\FlightPromotionController;
use App\Http\Controllers\Api\V1\FlightSearchController;
use App\Http\Controllers\Api\V1\HotelRoomsController;
use App\Http\Controllers\Api\V1\HotelSearchController;
use App\Http\Controllers\Api\V1\MobileAuthController;
use App\Http\Controllers\Api\V1\MobileCheckoutController;
use App\Http\Controllers\Api\V1\ServiceCatalogController;
use App\Http\Controllers\Api\V1\ServiceEnquiryController;
use App\Http\Controllers\HotelBookingRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('app/bootstrap', AppBootstrapController::class)->name('app.bootstrap');
    Route::get('services', ServiceCatalogController::class)->name('services.index');
    Route::get('enquiries/options', [ServiceEnquiryController::class, 'options'])->middleware('throttle:60,1')->name('enquiries.options');
    Route::post('enquiries/car-hire', [ServiceEnquiryController::class, 'carHire'])->middleware('throttle:8,1')->name('enquiries.car-hire');
    Route::post('enquiries/visa', [ServiceEnquiryController::class, 'visa'])->middleware('throttle:8,1')->name('enquiries.visa');
    Route::get('flights/promotions', FlightPromotionController::class)->middleware('throttle:60,1')->name('flights.promotions');
    Route::post('flights/search', FlightSearchController::class)
        ->middleware('throttle:30,1')
        ->name('flights.search');
    Route::get('flights/offers/{offer}', FlightOfferController::class)
        ->middleware('throttle:60,1')
        ->name('flights.offers.show');
    Route::post('hotels/search', HotelSearchController::class)
        ->middleware('throttle:30,1')
        ->name('hotels.search');
    Route::get('hotels/offers/{offer}/rooms', HotelRoomsController::class)
        ->middleware('throttle:30,1')
        ->name('hotels.offers.rooms');
    Route::post('flights/offers/{offer}/checkout', [MobileCheckoutController::class, 'flight'])
        ->middleware('throttle:10,1')
        ->name('flights.checkout');
    Route::post('hotels/offers/{offer}/request', HotelBookingRequestController::class)
        ->middleware('throttle:8,1')
        ->name('hotels.request');
    Route::post('hotels/offers/{offer}/checkout', [MobileCheckoutController::class, 'hotel'])
        ->middleware('throttle:10,1')
        ->name('hotels.checkout');
    Route::get('payments/{attempt}/status', [MobileCheckoutController::class, 'status'])
        ->middleware('throttle:60,1')
        ->name('payments.status');
    Route::post('bookings/lookup', BookingLookupController::class)
        ->middleware('throttle:10,1')
        ->name('bookings.lookup');
    Route::post('auth/login', [MobileAuthController::class, 'login'])->middleware('throttle:10,1')->name('auth.login');
    Route::post('auth/register', [MobileAuthController::class, 'register'])->middleware('throttle:5,1')->name('auth.register');
    Route::middleware('mobile.auth')->group(function (): void {
        Route::get('auth/me', [MobileAuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [MobileAuthController::class, 'logout'])->name('auth.logout');
        Route::get('account/bookings', [MobileAuthController::class, 'bookings'])->name('account.bookings');
    });
    Route::post('analytics/events', AnalyticsEventController::class)
        ->middleware('throttle:120,1')
        ->name('analytics.events.store');
});
