<?php

return [
    ['id' => 'flights', 'label' => 'Flights', 'icon' => 'bi-airplane', 'items' => [
        ['label' => 'Search Flights', 'icon' => 'bi-search', 'route' => 'crm.travel.flights.index', 'active' => ['crm.travel.flights.*', 'crm.flights.*'], 'permission' => 'bookings.view'],
        ['label' => 'Homepage Offers', 'icon' => 'bi-tags', 'route' => 'crm.flight-offers.index', 'active' => 'crm.flight-offers.*', 'permission' => 'offers.manage'],
        ['label' => 'Fare Rules', 'icon' => 'bi-card-checklist', 'route' => 'crm.fair-rules.index', 'active' => 'crm.fair-rules.*', 'permission' => 'bookings.manage'],
        ['label' => 'Add-ons', 'icon' => 'bi-puzzle', 'route' => 'crm.addons.index', 'active' => 'crm.addons.*', 'parameters' => ['type' => 'flight'], 'permission' => 'offers.manage'],
        ['label' => 'Operational Logs', 'icon' => 'bi-journal-text', 'route' => 'crm.travel-logs.index', 'active' => 'crm.travel-logs.*', 'parameters' => ['product' => 'flight'], 'permission' => 'integrations.view'],
    ]],
    ['id' => 'hotels', 'label' => 'Hotels', 'icon' => 'bi-buildings', 'items' => [
        ['label' => 'Search Hotels', 'icon' => 'bi-search', 'route' => 'crm.travel.hotels.index', 'active' => ['crm.travel.hotels.*', 'crm.hotels.*'], 'permission' => 'bookings.view'],
        ['label' => 'Add-ons', 'icon' => 'bi-puzzle', 'route' => 'crm.addons.index', 'active' => 'crm.addons.*', 'parameters' => ['type' => 'hotel'], 'permission' => 'offers.manage'],
        ['label' => 'Operational Logs', 'icon' => 'bi-journal-text', 'route' => 'crm.travel-logs.index', 'active' => 'crm.travel-logs.*', 'parameters' => ['product' => 'hotel'], 'permission' => 'integrations.view'],
    ]],
    ['id' => 'visas', 'label' => 'Visas', 'icon' => 'bi-ticket-perforated', 'items' => [
        ['label' => 'Visa Enquiries', 'icon' => 'bi-envelope', 'route' => 'crm.service-enquiries.index', 'active' => 'crm.service-enquiries.*', 'parameters' => ['type' => 'visa_enquiry'], 'permission' => 'services.view'],
        ['label' => 'Visa Services', 'icon' => 'bi-passport', 'route' => 'crm.visas.index', 'active' => 'crm.visas.*', 'permission' => 'services.manage'],
        ['label' => 'Applications', 'icon' => 'bi-file-person', 'route' => 'crm.visa-applications.index', 'active' => 'crm.visa-applications.*', 'permission' => 'services.view'],
        ['label' => 'Operational Logs', 'icon' => 'bi-journal-text', 'route' => 'crm.travel-logs.index', 'active' => 'crm.travel-logs.*', 'parameters' => ['product' => 'visa'], 'permission' => 'integrations.view'],
    ]],
    ['id' => 'car-hire', 'label' => 'Car Hire', 'icon' => 'bi-car-front', 'items' => [
        ['label' => 'Car Hire Requests', 'icon' => 'bi-envelope', 'route' => 'crm.service-enquiries.index', 'active' => 'crm.service-enquiries.*', 'parameters' => ['type' => 'car_hire'], 'permission' => 'services.view'],
        ['label' => 'Partner Enquiries', 'icon' => 'bi-people', 'route' => 'crm.partner-enquiries.index', 'active' => 'crm.partner-enquiries.*', 'permission' => 'services.view'],
        ['label' => 'Operational Logs', 'icon' => 'bi-journal-text', 'route' => 'crm.travel-logs.index', 'active' => 'crm.travel-logs.*', 'parameters' => ['product' => 'car'], 'permission' => 'integrations.view'],
    ]],
];
