<?php

use App\Http\Controllers\Admin\AddonController;
use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\FairRuleController;
use App\Http\Controllers\Admin\FlightOrderController;
use App\Http\Controllers\Admin\FlightOfferController;
use App\Http\Controllers\Admin\HotelOrderController;
use App\Http\Controllers\Admin\PartnerEnquiryController;
use App\Http\Controllers\Admin\ServiceEnquiryController as AdminServiceEnquiryController;
use App\Http\Controllers\Admin\TravelLogController;
use App\Http\Controllers\Admin\VisaApplicationController;
use App\Http\Controllers\Admin\VisaController;
use Illuminate\Support\Facades\Route;

Route::resource('flight-offers', FlightOfferController::class)->except('show')->middleware('permission:offers.manage');
Route::get('/flights/offers/{offer}/book', [FlightOrderController::class, 'create'])->middleware('permission:bookings.manage')->name('flights.orders.create');
Route::post('/flights/offers/{offer}/book', [FlightOrderController::class, 'store'])->middleware(['permission:bookings.manage', 'throttle:10,1'])->name('flights.orders.store');
Route::get('/flights/orders/{order}', [FlightOrderController::class, 'show'])->middleware('permission:bookings.view')->name('flights.orders.show');
Route::post('/flights/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->whereUuid('booking')->middleware('permission:bookings.manage')->name('flights.bookings.cancel');
Route::get('/hotels/offers/{offer}/book', [HotelOrderController::class, 'create'])->middleware('permission:bookings.manage')->name('hotels.orders.create');
Route::post('/hotels/offers/{offer}/book', [HotelOrderController::class, 'store'])->middleware(['permission:bookings.manage', 'throttle:10,1'])->name('hotels.orders.store');
Route::resource('fair-rules', FairRuleController::class)->except(['show'])->middleware('permission:bookings.manage');
Route::resource('addons', AddonController::class)->except(['show'])->middleware('permission:offers.manage');
Route::resource('visas', VisaController::class)->except(['show'])->middleware('permission:services.manage');
Route::get('/visa-applications', [VisaApplicationController::class, 'index'])->middleware('permission:services.view')->name('visa-applications.index');
Route::get('/visa-applications/{visaApplication}', [VisaApplicationController::class, 'show'])->middleware('permission:services.view')->name('visa-applications.show');
Route::put('/visa-applications/{visaApplication}', [VisaApplicationController::class, 'update'])->middleware('permission:services.manage')->name('visa-applications.update');
Route::get('/partner-enquiries', [PartnerEnquiryController::class, 'index'])->middleware('permission:services.view')->name('partner-enquiries.index');
Route::get('/service-enquiries', [AdminServiceEnquiryController::class, 'index'])->middleware('permission:services.view')->name('service-enquiries.index');
Route::get('/service-enquiries/{serviceEnquiry}', [AdminServiceEnquiryController::class, 'show'])->whereUuid('serviceEnquiry')->middleware('permission:services.view')->name('service-enquiries.show');
Route::put('/service-enquiries/{serviceEnquiry}', [AdminServiceEnquiryController::class, 'update'])->whereUuid('serviceEnquiry')->middleware('permission:services.manage')->name('service-enquiries.update');
Route::post('/service-enquiries/{serviceEnquiry}/retry-email', [AdminServiceEnquiryController::class, 'retryEmail'])->whereUuid('serviceEnquiry')->middleware(['permission:services.manage', 'throttle:5,1'])->name('service-enquiries.retry-email');
Route::get('/partner-enquiries/{partnerEnquiry}', [PartnerEnquiryController::class, 'show'])->middleware('permission:services.view')->name('partner-enquiries.show');
Route::put('/partner-enquiries/{partnerEnquiry}', [PartnerEnquiryController::class, 'update'])->middleware('permission:services.manage')->name('partner-enquiries.update');
Route::post('/partner-enquiries/{partnerEnquiry}/retry-email', [PartnerEnquiryController::class, 'retryEmail'])->middleware(['permission:services.manage', 'throttle:5,1'])->name('partner-enquiries.retry-email');
Route::get('/travel-logs/{product}', [TravelLogController::class, 'index'])->whereIn('product', ['all', 'flight', 'hotel', 'visa', 'car'])->middleware('permission:integrations.view')->name('travel-logs.index');
Route::get('/travel-log/{travelLog}', [TravelLogController::class, 'show'])->middleware('permission:integrations.view')->name('travel-logs.show');
