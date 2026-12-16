<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Keep existing bookmarks and enquiry emails working after the move.
foreach ([
    '/flights/search' => ['crm.travel.flights.index', 'bookings.view'],
    '/flights/offers/{offer}/book' => ['crm.flights.orders.create', 'bookings.manage'],
    '/flights/orders/{order}' => ['crm.flights.orders.show', 'bookings.view'],
    '/hotels/search' => ['crm.travel.hotels.index', 'bookings.view'],
    '/hotels/results' => ['crm.travel.hotels.results', 'bookings.view'],
    '/hotels/offers/{offer}/book' => ['crm.hotels.orders.create', 'bookings.manage'],
    '/flight-offers' => ['crm.flight-offers.index', 'offers.manage'],
    '/flight-offers/create' => ['crm.flight-offers.create', 'offers.manage'],
    '/flight-offers/{flight_offer}/edit' => ['crm.flight-offers.edit', 'offers.manage'],
    '/fair-rules' => ['crm.fair-rules.index', 'bookings.manage'],
    '/fair-rules/create' => ['crm.fair-rules.create', 'bookings.manage'],
    '/fair-rules/{fair_rule}/edit' => ['crm.fair-rules.edit', 'bookings.manage'],
    '/addons' => ['crm.addons.index', 'offers.manage'],
    '/addons/create' => ['crm.addons.create', 'offers.manage'],
    '/addons/{addon}/edit' => ['crm.addons.edit', 'offers.manage'],
    '/visas' => ['crm.visas.index', 'services.manage'],
    '/visas/create' => ['crm.visas.create', 'services.manage'],
    '/visas/{visa}/edit' => ['crm.visas.edit', 'services.manage'],
    '/visa-applications' => ['crm.visa-applications.index', 'services.view'],
    '/visa-applications/{visaApplication}' => ['crm.visa-applications.show', 'services.view'],
    '/service-enquiries' => ['crm.service-enquiries.index', 'services.view'],
    '/service-enquiries/{serviceEnquiry}' => ['crm.service-enquiries.show', 'services.view'],
    '/partner-enquiries' => ['crm.partner-enquiries.index', 'services.view'],
    '/partner-enquiries/{partnerEnquiry}' => ['crm.partner-enquiries.show', 'services.view'],
    '/travel-logs/{product}' => ['crm.travel-logs.index', 'integrations.view'],
    '/travel-log/{travelLog}' => ['crm.travel-logs.show', 'integrations.view'],
] as $path => [$target, $permission]) {
    Route::get($path, fn (Request $request) => redirect()->route($target, [
        ...$request->query(),
        ...$request->route()->parameters(),
    ]))->middleware('permission:'.$permission);
}
