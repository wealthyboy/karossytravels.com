<?php

return [
    'environment' => env('AMADEUS_ENVIRONMENT', 'sandbox'),
    'client_id' => env('AMADEUS_CLIENT_ID'),
    'client_secret' => env('AMADEUS_CLIENT_SECRET'),
    'guest_office_id' => env('AMADEUS_GUEST_OFFICE_ID'),
    'timeout' => 45,
];
