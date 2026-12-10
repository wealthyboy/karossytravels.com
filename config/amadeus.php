<?php

return [
    'production' => [
        'base_url' => env('AMADEUS_PRODUCTION_BASE_URL'),
        'client_id' => env('AMADEUS_PRODUCTION_CLIENT_ID'),
        'client_secret' => env('AMADEUS_PRODUCTION_CLIENT_SECRET'),
        'guest_office_id' => env('AMADEUS_PRODUCTION_GUEST_OFFICE_ID'),
        'sales_enabled' => (bool) env('AMADEUS_PRODUCTION_SALES_ENABLED', false),
        'timeout' => 15,
        'contact_address' => [
            'lines' => [env('AMADEUS_AGENCY_ADDRESS_LINE')],
            'cityName' => env('AMADEUS_AGENCY_CITY'),
            'countryCode' => env('AMADEUS_AGENCY_COUNTRY'),
            'postalCode' => env('AMADEUS_AGENCY_POSTCODE'),
        ],
    ],
    'environment' => env('AMADEUS_ENVIRONMENT', 'sandbox'),
    'client_id' => env('AMADEUS_CLIENT_ID'),
    'client_secret' => env('AMADEUS_CLIENT_SECRET'),
    'guest_office_id' => env('AMADEUS_GUEST_OFFICE_ID'),
    'timeout' => 45,
];
