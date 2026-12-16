<?php

return [
    'region' => env('ZOHO_REGION', 'com'),
    'client_id' => env('ZOHO_CLIENT_ID'),
    'client_secret' => env('ZOHO_CLIENT_SECRET'),
    'mail' => [
        'refresh_token' => env('ZOHO_MAIL_REFRESH_TOKEN'),
        'accounts' => json_decode(env('ZOHO_MAIL_ACCOUNTS', '[]'), true) ?: [],
        'booking_copy_to' => env('ZOHO_BOOKING_COPY_TO', 'bookings@achusystems.com'),
    ],
    'campaigns' => ['refresh_token' => env('ZOHO_CAMPAIGNS_REFRESH_TOKEN')],
];
