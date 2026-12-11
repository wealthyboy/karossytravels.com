<?php

use App\Http\Controllers\Admin\AddonController;
use App\Http\Controllers\Admin\AnalyticsEventController;
use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\BookingHoldSettingController;
use App\Http\Controllers\Admin\FlightDealController;
use App\Http\Controllers\Admin\CurrencySettingController;
use App\Http\Controllers\Admin\GeneralSettingController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FairRuleController;
use App\Http\Controllers\Admin\FlightOrderController;
use App\Http\Controllers\Admin\FlightOfferController;
use App\Http\Controllers\Admin\FlightRevalidationController;
use App\Http\Controllers\Admin\FlightSearchController;
use App\Http\Controllers\Admin\FlightSearchPageController;
use App\Http\Controllers\Admin\HolidayPackageController as AdminHolidayPackageController;
use App\Http\Controllers\Admin\HotelOrderController;
use App\Http\Controllers\Admin\HotelBookingSettingController;
use App\Http\Controllers\Admin\HotelSearchPageController;
use App\Http\Controllers\Admin\PartnerEnquiryController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\PricingSettingController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SectionController;
use App\Http\Controllers\Admin\ServiceEnquiryController as AdminServiceEnquiryController;
use App\Http\Controllers\Admin\TravelLogController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VisaApplicationController;
use App\Http\Controllers\Admin\VisaController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Web\AccountBookingController;
use App\Http\Controllers\Web\CarPartnerController;
use App\Http\Controllers\Web\FlightCheckoutController;
use App\Http\Controllers\Web\CrmInvoicePaymentController;
use App\Http\Controllers\Web\FlightResultsController;
use App\Http\Controllers\Web\FlightRevalidationController as WebFlightRevalidationController;
use App\Http\Controllers\Web\FlightReviewController;
use App\Http\Controllers\Web\FlightSearchController as WebFlightSearchController;
use App\Http\Controllers\Web\HolidayPackageController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\HotelResultsController;
use App\Http\Controllers\Web\HotelRoomsController;
use App\Http\Controllers\Web\HotelCheckoutController;
use App\Http\Controllers\Web\ManageBookingController;
use App\Http\Controllers\Web\PaystackWebhookController;
use App\Http\Controllers\Web\VisaServiceController;
use App\Http\Controllers\Web\ServiceEnquiryController;
use App\Http\Controllers\Web\PublicEnquiryController;
use App\Http\Controllers\Crm\BookingController as CrmBookingController;
use App\Http\Controllers\Crm\CallCenterController as CrmCallCenterController;
use App\Http\Controllers\Crm\CustomerController as CrmCustomerController;
use App\Http\Controllers\Crm\DashboardController as CrmDashboardController;
use App\Http\Controllers\Crm\FlightQuoteController as CrmFlightQuoteController;
use App\Http\Controllers\Crm\InboxController as CrmInboxController;
use App\Http\Controllers\Crm\TravelDeskController as CrmTravelDeskController;
use App\Http\Controllers\Crm\WorkspaceController as CrmWorkspaceController;
use App\Support\EnquiryForms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

// Register the CRM root before the public homepage. A domain-constrained route
// must win this match when crm.karossytravels.online receives a request for /.
if ($crmDomain = config('crm.domain')) {
    Route::domain($crmDomain)
        ->middleware(['auth', 'permission:dashboard.view'])
        ->get('/', CrmDashboardController::class)
        ->name('crm.dashboard');
}

Route::get('/', HomeController::class)->name('home');
Route::get('/book-flights', fn () => redirect()->to(route('home', ['service' => 'flights']).'#travel-search', 301))->name('book-flights');
Route::get('/book-hotels', fn () => redirect()->to(route('home', ['service' => 'hotels']).'#travel-search', 301))->name('book-hotels');
Route::view('/about-karossy', 'pages.about')->name('about');

foreach (EnquiryForms::pages() as $type => $page) {
    if ($type !== 'study_abroad') {
        Route::view($page['path'], 'pages.enquiry', [...$page, 'enquiryType' => $type])->name($page['route']);
    }
    Route::post($page['path'], [PublicEnquiryController::class, 'store'])->defaults('enquiry_type', $type)
        ->middleware('throttle:8,1')->name($page['route'].'.store');
}

Route::get('/visas', [VisaServiceController::class, 'index'])->name('visas.index');
Route::get('/visa-enquiry', [ServiceEnquiryController::class, 'visa'])->name('visas.enquiry');
Route::post('/visa-enquiry', [ServiceEnquiryController::class, 'storeVisa'])->middleware('throttle:8,1')->name('visas.enquiry.store');
Route::get('/visas/results', [VisaServiceController::class, 'results'])->name('visas.results');
Route::post('/visas/applications/{application}/payment/verify', [VisaServiceController::class, 'verify'])->middleware('throttle:20,1')->name('visas.payment.verify');
Route::get('/visas/applications/{application}/complete', [VisaServiceController::class, 'complete'])->name('visas.complete');
Route::get('/visas/{visa}/checkout', [VisaServiceController::class, 'checkout'])->name('visas.checkout');
Route::post('/visas/{visa}/payment/initialize', [VisaServiceController::class, 'initialize'])->middleware('throttle:8,1')->name('visas.payment.initialize');
Route::get('/visas/{visa}', [VisaServiceController::class, 'show'])->name('visas.show');
Route::get('/cars/partner-with-us', [CarPartnerController::class, 'index'])->name('cars.partners');
Route::get('/car-hire', [ServiceEnquiryController::class, 'carHire'])->name('cars.hire');
Route::post('/car-hire', [ServiceEnquiryController::class, 'storeCarHire'])->middleware('throttle:8,1')->name('cars.hire.store');
Route::post('/cars/partner-with-us', [CarPartnerController::class, 'store'])->middleware('throttle:8,1')->name('cars.partners.store');
Route::get('/holidays', [HolidayPackageController::class, 'index'])->name('holidays.index');
Route::get('/holidays/{holidayPackage}', [HolidayPackageController::class, 'show'])->name('holidays.show');
Route::view('/student-study-program', 'study-program')->name('study-program');
Route::get('/manage-booking', [ManageBookingController::class, 'index'])->name('manage-booking.index');
Route::post('/manage-booking', [ManageBookingController::class, 'lookup'])->middleware('throttle:10,1')->name('manage-booking.lookup');
Route::get('/manage-booking/{booking}', [ManageBookingController::class, 'show'])
    ->whereUuid('booking')->middleware('signed')->name('manage-booking.show');
Route::get('/flights/results', FlightResultsController::class)->middleware('throttle:30,1')->name('flights.results');
Route::post('/flights/search', WebFlightSearchController::class)->middleware('throttle:30,1')->name('flights.search.store');
Route::get('/hotels/results', HotelResultsController::class)->middleware('throttle:30,1')->name('hotels.results');
Route::post('/hotels/search', [HotelResultsController::class, 'search'])->middleware('throttle:30,1')->name('hotels.search.store');
Route::get('/hotels/offers/{offer}/rooms', HotelRoomsController::class)->name('hotels.rooms');
Route::get('/hotels/offers/{offer}/checkout', [HotelCheckoutController::class, 'show'])->name('hotels.checkout');
Route::post('/hotels/offers/{offer}/checkout/payment', [HotelCheckoutController::class, 'initialize'])->middleware('throttle:5,1')->name('hotels.checkout.payment');
Route::post('/hotels/offers/{offer}/checkout/verify', [HotelCheckoutController::class, 'verify'])->middleware('throttle:30,1')->name('hotels.checkout.verify');
Route::get('/hotels/checkout/complete/{order}', [HotelCheckoutController::class, 'complete'])->name('hotels.checkout.complete');
Route::get('/flights/review/{offer}', FlightReviewController::class)->name('flights.review');
Route::post('/flights/offers/{offer}/revalidate', WebFlightRevalidationController::class)
    ->middleware('throttle:20,1')->name('flights.offers.revalidate');
Route::get('/checkout/{offer}/travellers', [FlightCheckoutController::class, 'travellers'])->name('checkout.travellers');
Route::post('/checkout/{offer}/travellers', [FlightCheckoutController::class, 'storeTravellers'])->name('checkout.travellers.store');
Route::get('/checkout/{offer}/payment', [FlightCheckoutController::class, 'payment'])->name('checkout.payment');
Route::post('/checkout/{offer}/payment/initialize', [FlightCheckoutController::class, 'confirm'])
    ->middleware('throttle:5,1')->name('checkout.payment.initialize');
Route::post('/checkout/{offer}/payment/verify', [FlightCheckoutController::class, 'verifyPayment'])
    ->middleware('throttle:30,1')->name('checkout.payment.verify');
Route::get('/checkout/complete/{order}', [FlightCheckoutController::class, 'complete'])->name('checkout.complete');
Route::get('/booking-hold/{order}/pay', [FlightCheckoutController::class, 'holdPayment'])->middleware('signed')->name('checkout.hold.pay');
Route::post('/booking-hold/{order}/pay/initialize', [FlightCheckoutController::class, 'holdPaymentInitialize'])->middleware(['signed:relative', 'throttle:8,1'])->name('checkout.hold.pay.initialize');
Route::post('/booking-hold/{order}/pay/verify', [FlightCheckoutController::class, 'holdPaymentVerify'])->middleware(['signed:relative', 'throttle:20,1'])->name('checkout.hold.pay.verify');
Route::get('/invoice/{order}/pay', [CrmInvoicePaymentController::class, 'show'])->middleware('signed')->name('crm.invoice.pay');
Route::post('/invoice/{order}/pay/initialize', [CrmInvoicePaymentController::class, 'initialize'])->middleware(['signed:relative', 'throttle:8,1'])->name('crm.invoice.pay.initialize');
Route::post('/invoice/{order}/pay/verify', [CrmInvoicePaymentController::class, 'verify'])->middleware(['signed:relative', 'throttle:20,1'])->name('crm.invoice.pay.verify');
Route::get('/invoice/{order}/paid', [CrmInvoicePaymentController::class, 'paid'])->name('crm.invoice.paid');
Route::post('/webhooks/paystack', PaystackWebhookController::class)->name('webhooks.paystack');
Route::middleware('auth')->group(function (): void {
    Route::get('/account/bookings', [AccountBookingController::class, 'index'])->name('account.bookings.index');
    Route::get('/account/bookings/{booking}', [AccountBookingController::class, 'show'])->whereUuid('booking')->name('account.bookings.show');
});
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:registration')->name('register.store');
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.update');
});
Route::prefix('support/live-chat')->as('visitor-chat.')->middleware('throttle:visitor-chat')->group(function () {
    $chat = \App\Http\Controllers\Web\VisitorChatController::class;
    Route::get('/', [$chat, 'show'])->block(10, 10)->name('show');
    Route::post('/', [$chat, 'start'])->middleware('throttle:visitor-chat-start')->block(10, 10)->name('start');
    Route::post('/rooms/{room}/messages', [$chat, 'send'])->middleware('throttle:visitor-chat-send')->block(10, 10)->name('send');
    Route::post('/rooms/{room}/close', [$chat, 'close'])->block(10, 10)->name('close');
    Route::get('/files/{file}', [$chat, 'download'])->name('files');
});

// Customer chat API for signed-in accounts.
Route::prefix('support/chat')->as('support.chat.')->middleware(['auth', 'throttle:120,1'])->group(function () {
    $chat = \App\Http\Controllers\Crm\ChatController::class;
    Route::get('/rooms', [$chat, 'index'])->name('index');
    Route::post('/rooms', [$chat, 'store'])->middleware('throttle:10,1')->name('store');
    Route::get('/rooms/{room}', [$chat, 'show'])->name('show');
    Route::get('/rooms/{room}/messages', [$chat, 'messages'])->name('messages');
    Route::post('/rooms/{room}/messages', [$chat, 'send'])->middleware('throttle:30,1')->name('send');
    Route::post('/rooms/{room}/read', [$chat, 'read'])->name('read');
    Route::get('/files/{file}', [$chat, 'download'])->name('files');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');

$registerCrmRoutes = function (bool $includeDashboard = true): void {
    Route::get('/team', [\App\Http\Controllers\Crm\TeamController::class, 'index'])->middleware('permission:team.manage')->name('team.index');
    Route::post('/presence', [\App\Http\Controllers\Crm\TeamController::class, 'heartbeat'])->middleware('permission:dashboard.view')->name('presence');
    Route::resource('users', UserController::class)->only(['index', 'create', 'store'])->middleware('permission:team.manage');
    Route::delete('/roles/bulk', [RoleController::class, 'bulkDestroy'])->middleware('permission:team.manage')->name('roles.bulk-destroy');
    Route::delete('/permissions/bulk', [PermissionController::class, 'bulkDestroy'])->middleware('permission:team.manage')->name('permissions.bulk-destroy');
    Route::resource('roles', RoleController::class)->except('show')->middleware('permission:team.manage');
    Route::resource('permissions', PermissionController::class)->except('show')->middleware('permission:team.manage');
    Route::get('/tasks', [\App\Http\Controllers\Crm\TaskController::class, 'index'])->middleware('permission:dashboard.view')->name('tasks.index');
    Route::post('/tasks', [\App\Http\Controllers\Crm\TaskController::class, 'store'])->middleware('permission:customers.manage')->name('tasks.store');
    Route::put('/tasks/{task}', [\App\Http\Controllers\Crm\TaskController::class, 'update'])->middleware('permission:dashboard.view')->name('tasks.update');

    // CRM function endpoints; public website views and booking UI are unchanged.
    Route::prefix('functions')->as('functions.')->middleware(\App\Http\Middleware\RequireActiveCrmStaff::class)->group(function () {
        $chat = \App\Http\Controllers\Crm\ChatController::class;
        Route::middleware('permission:dashboard.view')->group(function () use ($chat) {
            Route::get('/chat/presence', [$chat, 'presence'])->name('chat.presence');
            Route::get('/chat/rooms', [$chat, 'index'])->name('chat.index');
            Route::post('/chat/rooms', [$chat, 'store'])->middleware('throttle:30,1')->name('chat.store');
            Route::get('/chat/rooms/{room}', [$chat, 'show'])->name('chat.show');
            Route::get('/chat/rooms/{room}/messages', [$chat, 'messages'])->name('chat.messages');
            Route::post('/chat/rooms/{room}/messages', [$chat, 'send'])->middleware('throttle:60,1')->name('chat.send');
            Route::post('/chat/rooms/{room}/read', [$chat, 'read'])->name('chat.read');
            Route::post('/chat/rooms/{room}/members', [$chat, 'members'])->name('chat.members');
            Route::put('/chat/rooms/{room}/assignment', [$chat, 'assign'])->name('chat.assign');
            Route::patch('/chat/rooms/{room}', [$chat, 'update'])->name('chat.update');
            Route::get('/chat/files/{file}', [$chat, 'download'])->name('chat.files');
        });
        Route::get('/currencies', [\App\Http\Controllers\Crm\CurrencyController::class, 'index'])->middleware('permission:offers.manage')->name('currencies.index');
        Route::put('/currencies', [\App\Http\Controllers\Crm\CurrencyController::class, 'update'])->middleware('permission:offers.manage')->name('currencies.update');
        Route::get('/pricing', [\App\Http\Controllers\Crm\PricingController::class, 'index'])->middleware('permission:offers.manage')->name('pricing.index');
        Route::put('/pricing/{product}', [\App\Http\Controllers\Crm\PricingController::class, 'update'])->whereIn('product', ['airline', 'hotel'])->middleware('permission:offers.manage')->name('pricing.update');
        Route::get('/supplier-tickets', [\App\Http\Controllers\Crm\TicketRecordController::class, 'supplierTickets'])->middleware('permission:bookings.view')->name('supplier-tickets');
        Route::resource('ticket-records', \App\Http\Controllers\Crm\TicketRecordController::class)->except(['create', 'edit'])->parameters(['ticket-records' => 'ticketRecord'])->middleware('permission:bookings.manage');
        Route::resource('campaigns', \App\Http\Controllers\Crm\CampaignController::class)->except(['create', 'edit'])->middleware('permission:marketing.manage');
        Route::post('/campaigns/{campaign}/sync', [\App\Http\Controllers\Crm\CampaignController::class, 'sync'])->middleware(['permission:marketing.manage', 'throttle:5,1'])->name('campaigns.sync');
        Route::get('/integrations', function () {
            return response()->json(['zoho_region' => config('zoho.region'), 'mailboxes' => collect(config('zoho.mail.accounts'))->map(fn ($account) => ['address' => $account['address'] ?? null]), 'mail_configured' => (bool) (config('zoho.client_id') && config('zoho.client_secret') && config('zoho.mail.refresh_token') && config('zoho.mail.accounts')), 'campaigns_configured' => (bool) (config('zoho.client_id') && config('zoho.client_secret') && config('zoho.campaigns.refresh_token'))]);
        })->middleware('permission:team.manage')->name('integrations');
    });

    if ($includeDashboard) {
        Route::get('/', CrmDashboardController::class)->middleware('permission:dashboard.view')->name('dashboard');
    }

    Route::get('/bookings/create', [CrmBookingController::class, 'create'])->middleware('permission:bookings.manage')->name('bookings.create');
    Route::get('/bookings', [CrmBookingController::class, 'index'])->middleware('permission:bookings.view')->name('bookings.index');
    Route::get('/bookings/{booking}', [CrmBookingController::class, 'show'])->middleware('permission:bookings.view')->name('bookings.show');
    Route::put('/bookings/{booking}/assignment', [CrmBookingController::class, 'assign'])->middleware('permission:bookings.manage')->name('bookings.assign');
    Route::post('/calls/phone-heartbeat', [CrmCallCenterController::class, 'phoneHeartbeat'])->middleware('permission:dashboard.view')->name('calls.phone-heartbeat');
    Route::post('/calls/decline', [CrmCallCenterController::class, 'declineCaller'])->middleware('permission:dashboard.view')->name('calls.decline');
    Route::get('/calls/transfer-agents', [CrmCallCenterController::class, 'transferAgents'])->middleware('permission:dashboard.view')->name('calls.transfer-agents');
    Route::get('/calls', [CrmCallCenterController::class, 'index'])->middleware('permission:dashboard.view')->name('calls.index');
    Route::put('/calls/availability', [CrmCallCenterController::class, 'updateStatus'])->middleware('permission:dashboard.view')->name('calls.availability');
    Route::put('/calls/departments/{queue}', [CrmCallCenterController::class, 'updateDepartment'])->middleware('permission:team.manage')->name('calls.departments.update');
    Route::post('/calls/log', [CrmCallCenterController::class, 'store'])->middleware('permission:dashboard.view')->name('calls.store');
    Route::get('/chat', [\App\Http\Controllers\Crm\ChatController::class, 'workspace'])->middleware([\App\Http\Middleware\RequireActiveCrmStaff::class, 'permission:dashboard.view'])->name('chat.index');
    Route::get('/inbox', [CrmInboxController::class, 'index'])->middleware('permission:dashboard.view')->name('inbox.index');
    Route::get('/travel/flights', [CrmTravelDeskController::class, 'flights'])->middleware('permission:bookings.view')->name('travel.flights.index');
    Route::post('/travel/flights/search', [CrmTravelDeskController::class, 'searchFlights'])->middleware(['permission:bookings.view', 'throttle:30,1'])->name('travel.flights.search');
    Route::post('/travel/flights/offers/{offer}/revalidate', [CrmFlightQuoteController::class, 'revalidate'])->middleware(['permission:bookings.manage', 'throttle:20,1'])->name('travel.flights.revalidate');
    Route::get('/travel/flights/offers/{offer}/invoice', [CrmFlightQuoteController::class, 'create'])->middleware('permission:bookings.manage')->name('travel.flights.quote.create');
    Route::post('/travel/flights/offers/{offer}/invoice', [CrmFlightQuoteController::class, 'store'])->middleware(['permission:bookings.manage', 'throttle:10,1'])->name('travel.flights.quote.store');
    Route::get('/travel/hotels', [CrmTravelDeskController::class, 'hotels'])->middleware('permission:bookings.view')->name('travel.hotels.index');
    Route::get('/travel/hotels/results', [CrmTravelDeskController::class, 'searchHotels'])->middleware(['permission:bookings.view', 'throttle:30,1'])->name('travel.hotels.results');
    Route::get('/customers', [CrmCustomerController::class, 'index'])->middleware('permission:customers.view')->name('customers.index');
    Route::get('/customers/create', [CrmCustomerController::class, 'create'])->middleware('permission:customers.manage')->name('customers.create');
    Route::post('/customers', [CrmCustomerController::class, 'store'])->middleware('permission:customers.manage')->name('customers.store');
    Route::get('/customers/{customer}', [CrmCustomerController::class, 'show'])->middleware('permission:customers.view')->name('customers.show');
    Route::post('/customers/{customer}/activities', [CrmCustomerController::class, 'storeActivity'])->middleware('permission:customers.manage')->name('customers.activities.store');
    Route::post('/customers/{customer}/tasks', [CrmCustomerController::class, 'storeTask'])->middleware('permission:customers.manage')->name('customers.tasks.store');
    Route::get('/{module}', [CrmWorkspaceController::class, 'show'])
        ->whereIn('module', ['sales', 'activities', 'notifications', 'promotions', 'analytics', 'hr', 'settings'])
        ->middleware('permission:dashboard.view')
        ->name('workspace');
};

// Local development uses /crm. Production sets CRM_DOMAIN so the same
// workspace opens directly at the dedicated CRM hostname.
if ($crmDomain = config('crm.domain')) {
    Route::domain($crmDomain)->as('crm.')->middleware('auth')->group(fn () => $registerCrmRoutes(false));
} else {
    Route::prefix('crm')->as('crm.')->middleware('auth')->group(fn () => $registerCrmRoutes());
}

Route::post('/currency', function (Request $request) {
    $supported = array_map('strtoupper', config('travel.currency.supported', ['NGN', 'USD']));
    $validated = $request->validate(['currency' => ['required', Rule::in([...$supported, 'AUTO'])]]);
    $request->session()->put('display_currency', $validated['currency']);
    if ($validated['currency'] !== 'AUTO' && $request->user()) {
        $request->user()->forceFill(['currency_code' => $validated['currency']])->save();
    }

    return back();
})->name('currency.update');

Route::prefix('admin')->name('admin.')->middleware('admin.hidden')->group(function (): void {
    Route::get('/', DashboardController::class)->middleware('permission:dashboard.view')->name('dashboard');
    Route::get('/flights/search', FlightSearchPageController::class)->middleware('permission:bookings.view')->name('flights.search');
    Route::resource('flight-offers', FlightOfferController::class)->except('show')->middleware('permission:offers.manage');
    Route::resource('flight-deals', FlightDealController::class)->except('show')->middleware('permission:offers.manage');
    Route::post('/flights/search', FlightSearchController::class)->middleware(['permission:bookings.view', 'throttle:30,1'])->name('flights.search.store');
    Route::post('/flights/offers/{offer}/revalidate', FlightRevalidationController::class)->middleware(['permission:bookings.manage', 'throttle:20,1'])->name('flights.offers.revalidate');
    Route::get('/flights/offers/{offer}/book', [FlightOrderController::class, 'create'])->middleware('permission:bookings.manage')->name('flights.orders.create');
    Route::post('/flights/offers/{offer}/book', [FlightOrderController::class, 'store'])->middleware(['permission:bookings.manage', 'throttle:10,1'])->name('flights.orders.store');
    Route::get('/flights/orders/{order}', [FlightOrderController::class, 'show'])->middleware('permission:bookings.view')->name('flights.orders.show');
    Route::get('/hotels/search', [HotelSearchPageController::class, 'index'])->middleware('permission:bookings.view')->name('hotels.search');
    Route::get('/hotels/results', [HotelSearchPageController::class, 'results'])->middleware(['permission:bookings.view', 'throttle:30,1'])->name('hotels.results');
    Route::get('/hotels/offers/{offer}/book', [HotelOrderController::class, 'create'])->middleware('permission:bookings.manage')->name('hotels.orders.create');
    Route::post('/hotels/offers/{offer}/book', [HotelOrderController::class, 'store'])->middleware(['permission:bookings.manage', 'throttle:10,1'])->name('hotels.orders.store');
    Route::get('/bookings', [BookingController::class, 'index'])->middleware('permission:bookings.view')->name('bookings.index');
    Route::get('/bookings/flights', [BookingController::class, 'flights'])->middleware('permission:bookings.view')->name('bookings.flights');
    Route::get('/bookings/hotels', [BookingController::class, 'hotels'])->middleware('permission:bookings.view')->name('bookings.hotels');
    Route::get('/bookings/visas', [BookingController::class, 'visas'])->middleware('permission:bookings.view')->name('bookings.visas');
    Route::get('/bookings/{booking}', [BookingController::class, 'show'])->whereUuid('booking')->middleware('permission:bookings.view')->name('bookings.show');
    Route::post('/bookings/{booking}/modify', [BookingController::class, 'modify'])->middleware('permission:bookings.manage')->name('bookings.modify');
    Route::post('/bookings/{booking}/void', [BookingController::class, 'voidTickets'])->middleware('permission:bookings.manage')->name('bookings.void');
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->middleware('permission:bookings.manage')->name('bookings.cancel');
    Route::get('/users/admins', [SectionController::class, 'admins'])->middleware('permission:team.manage')->name('users.admins');
    Route::redirect('/users/customers', '/admin/customers')->middleware('permission:customers.view')->name('users.customers');
    Route::delete('/customers/bulk', [CustomerController::class, 'bulkDestroy'])->middleware('permission:customers.manage')->name('customers.bulk-destroy');
    Route::resource('customers', CustomerController::class)->only(['create', 'store', 'edit', 'update', 'destroy'])->middleware('permission:customers.manage');
    Route::resource('customers', CustomerController::class)->only(['index', 'show'])->middleware('permission:customers.view');
    Route::redirect('/offers', '/admin/offers/b2c')->middleware('permission:offers.view')->name('offers.index');
    Route::get('/offers/b2c', [SectionController::class, 'b2cOffers'])->middleware('permission:offers.view')->name('offers.b2c');
    Route::get('/offers/b2b', [SectionController::class, 'b2bOffers'])->middleware('permission:offers.view')->name('offers.b2b');
    Route::get('/services', [SectionController::class, 'services'])->middleware('permission:services.view')->name('services.index');
    Route::get('/analytics', [SectionController::class, 'analytics'])->middleware('permission:analytics.view')->name('analytics.index');
    Route::get('/providers/sabre', [SectionController::class, 'sabreProvider'])->middleware('permission:integrations.view')->name('providers.sabre');
    Route::post('/providers/sabre/test', [SectionController::class, 'testSabreProvider'])->middleware(['permission:integrations.view', 'throttle:5,1'])->name('providers.sabre.test');
    Route::get('/settings', [GeneralSettingController::class, 'edit'])->middleware('permission:settings.manage')->name('settings.index');
    Route::get('/settings/general', [GeneralSettingController::class, 'edit'])->middleware('permission:settings.manage')->name('settings.general.edit');
    Route::put('/settings/general', [GeneralSettingController::class, 'update'])->middleware('permission:settings.manage')->name('settings.general.update');
    Route::get('/pricing/{product}', [PricingSettingController::class, 'edit'])->whereIn('product', ['airline', 'hotel'])->middleware('permission:offers.manage')->name('pricing.edit');
    Route::put('/pricing/{product}', [PricingSettingController::class, 'update'])->whereIn('product', ['airline', 'hotel'])->middleware('permission:offers.manage')->name('pricing.update');
    Route::get('/settings/currency', [CurrencySettingController::class, 'edit'])->middleware('permission:settings.manage')->name('settings.currency.edit');
    Route::put('/settings/currency', [CurrencySettingController::class, 'update'])->middleware('permission:settings.manage')->name('settings.currency.update');
    Route::post('/settings/currency/refresh', [CurrencySettingController::class, 'refresh'])->middleware(['permission:settings.manage', 'throttle:6,1'])->name('settings.currency.refresh');
    Route::get('/settings/booking-hold', [BookingHoldSettingController::class, 'edit'])->middleware('permission:settings.manage')->name('settings.booking-hold.edit');
    Route::put('/settings/booking-hold', [BookingHoldSettingController::class, 'update'])->middleware('permission:settings.manage')->name('settings.booking-hold.update');
    Route::get('/settings/hotels', [HotelBookingSettingController::class, 'edit'])->middleware('permission:settings.manage')->name('settings.hotel-booking.edit');
    Route::put('/settings/hotels', [HotelBookingSettingController::class, 'update'])->middleware('permission:settings.manage')->name('settings.hotel-booking.update');
    Route::delete('permissions/bulk', [PermissionController::class, 'bulkDestroy'])->middleware('permission:team.manage')->name('permissions.bulk-destroy');
    Route::resource('permissions', PermissionController::class)
        ->except('show')
        ->middleware('permission:team.manage');
    Route::resource('fair-rules', FairRuleController::class)->except(['show'])->middleware('permission:bookings.manage');
    Route::resource('addons', AddonController::class)->except(['show'])->middleware('permission:offers.manage');
    Route::resource('visas', VisaController::class)->except(['show'])->middleware('permission:services.manage');
    Route::get('/visa-applications', [VisaApplicationController::class, 'index'])->middleware('permission:services.view')->name('visa-applications.index');
    Route::get('/visa-applications/{visaApplication}', [VisaApplicationController::class, 'show'])->middleware('permission:services.view')->name('visa-applications.show');
    Route::put('/visa-applications/{visaApplication}', [VisaApplicationController::class, 'update'])->middleware('permission:services.manage')->name('visa-applications.update');
    Route::resource('holidays', AdminHolidayPackageController::class)->except(['show'])->middleware('permission:services.manage');
    Route::get('/partner-enquiries', [PartnerEnquiryController::class, 'index'])->middleware('permission:services.view')->name('partner-enquiries.index');
    Route::get('/service-enquiries', [AdminServiceEnquiryController::class, 'index'])->middleware('permission:services.view')->name('service-enquiries.index');
    Route::get('/service-enquiries/{serviceEnquiry}', [AdminServiceEnquiryController::class, 'show'])->whereUuid('serviceEnquiry')->middleware('permission:services.view')->name('service-enquiries.show');
    Route::put('/service-enquiries/{serviceEnquiry}', [AdminServiceEnquiryController::class, 'update'])->whereUuid('serviceEnquiry')->middleware('permission:services.manage')->name('service-enquiries.update');
    Route::post('/service-enquiries/{serviceEnquiry}/retry-email', [AdminServiceEnquiryController::class, 'retryEmail'])->whereUuid('serviceEnquiry')->middleware(['permission:services.manage', 'throttle:5,1'])->name('service-enquiries.retry-email');
    Route::get('/partner-enquiries/{partnerEnquiry}', [PartnerEnquiryController::class, 'show'])->middleware('permission:services.view')->name('partner-enquiries.show');
    Route::put('/partner-enquiries/{partnerEnquiry}', [PartnerEnquiryController::class, 'update'])->middleware('permission:services.manage')->name('partner-enquiries.update');
    Route::post('/partner-enquiries/{partnerEnquiry}/retry-email', [PartnerEnquiryController::class, 'retryEmail'])->middleware(['permission:services.manage', 'throttle:5,1'])->name('partner-enquiries.retry-email');
    Route::resource('analytics/events', AnalyticsEventController::class)
        ->only(['index', 'show', 'destroy'])
        ->names(['index' => 'analytics.events.index', 'show' => 'analytics.events.show', 'destroy' => 'analytics.events.destroy'])
        ->middleware('permission:analytics.view');
    Route::get('/travel-logs/{product}', [TravelLogController::class, 'index'])->whereIn('product', ['all', 'flight', 'hotel', 'visa', 'car'])->middleware('permission:integrations.view')->name('travel-logs.index');
    Route::get('/travel-log/{travelLog}', [TravelLogController::class, 'show'])->middleware('permission:integrations.view')->name('travel-logs.show');
    Route::delete('roles/bulk', [RoleController::class, 'bulkDestroy'])->middleware('permission:team.manage')->name('roles.bulk-destroy');
    Route::resource('roles', RoleController::class)
        ->except('show')
        ->middleware('permission:team.manage');
    Route::resource('users', UserController::class)
        ->only(['index', 'create', 'store'])
        ->middleware('permission:team.manage');
    Route::get('/workspace/{section}/{page}', [SectionController::class, 'workspace'])
        ->where(['section' => '[a-z0-9-]+', 'page' => '[a-z0-9-]+'])
        ->name('workspace');
});
