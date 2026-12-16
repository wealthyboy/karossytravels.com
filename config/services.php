<?php

return [
    'asterisk' => [
        'host' => env('ASTERISK_AMI_HOST', '127.0.0.1'),
        'port' => (int) env('ASTERISK_AMI_PORT', 5038),
        'username' => env('ASTERISK_AMI_USERNAME'),
        'password' => env('ASTERISK_AMI_PASSWORD'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'authorization_url' => env('GOOGLE_AUTHORIZATION_URL', 'https://accounts.google.com/o/oauth2/v2/auth'),
        'token_url' => env('GOOGLE_TOKEN_URL', 'https://oauth2.googleapis.com/token'),
        'userinfo_url' => env('GOOGLE_USERINFO_URL', 'https://openidconnect.googleapis.com/v1/userinfo'),
        'timeout' => (int) env('GOOGLE_AUTH_TIMEOUT', 15),
    ],

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    ],

    'travel' => [
        'provider' => env('TRAVEL_PROVIDER', 'fake'),
        'flight_provider' => env('FLIGHT_PROVIDER'),
        'mobile_flight_provider' => env('MOBILE_FLIGHT_PROVIDER'),
        'hotel_provider' => env('HOTEL_PROVIDER'),
        'travel_api' => [
            'environment' => env('TRAVEL_API_ENVIRONMENT', 'cert'),
            // `epr_v2` derives credentials from V1:EPR:PCC:DOMAIN and does not
            // require a separate application Client ID or Client Secret.
            'auth_scheme' => env('TRAVEL_API_AUTH_SCHEME', 'oauth_client'),
            'access_token' => env('TRAVEL_API_ACCESS_TOKEN'),
            'cert_url' => env('TRAVEL_API_CERT_URL'),
            'production_url' => env('TRAVEL_API_PRODUCTION_URL'),
            'client_id' => env('TRAVEL_API_CLIENT_ID'),
            'client_secret' => env('TRAVEL_API_CLIENT_SECRET'),
            'user_id' => env('TRAVEL_API_USER_ID'),
            'password' => env('TRAVEL_API_PASSWORD'),
            'application_id' => env('TRAVEL_API_APPLICATION_ID'),
            'epr' => env('TRAVEL_API_EPR'),
            'pcc' => env('TRAVEL_API_PCC'),
            'organization' => env('TRAVEL_API_ORGANIZATION'),
            'domain' => env('TRAVEL_API_DOMAIN'),
            'timeout' => (int) env('TRAVEL_API_TIMEOUT', 30),
            'token_path' => env('TRAVEL_API_TOKEN_PATH', '/v2/auth/token'),
            'flight_shop_path' => env('TRAVEL_API_FLIGHT_SHOP_PATH', '/v5/offers/shop'),
            'flight_revalidate_path' => env('TRAVEL_API_FLIGHT_REVALIDATE_PATH', '/v5/shop/flights/revalidate'),
            'order_create_path' => env('TRAVEL_API_ORDER_CREATE_PATH', '/v1/trip/orders/create'),
            'order_cancel_path' => env('TRAVEL_API_ORDER_CANCEL_PATH', '/v1/trip/orders/cancel'),
            'order_change_path' => env('TRAVEL_API_ORDER_CHANGE_PATH', '/v1/trip/orders/change'),
            'booking_create_path' => env('TRAVEL_API_BOOKING_CREATE_PATH', '/v1/trip/orders/createBooking'),
            'booking_get_path' => env('TRAVEL_API_BOOKING_GET_PATH', '/v1/trip/orders/getBooking'),
            'flight_ticket_fulfill_path' => env('TRAVEL_API_FLIGHT_TICKET_FULFILL_PATH', '/v1/trip/orders/fulfillFlightTickets'),
            'auto_ticket_paid_bookings' => filter_var(env('TRAVEL_API_AUTO_TICKET_PAID_BOOKINGS', true), FILTER_VALIDATE_BOOL),
            'ticketing_form_of_payment' => strtoupper((string) env('TRAVEL_API_TICKETING_FORM_OF_PAYMENT', 'CASH')),
            'ticketing_received_from' => env('TRAVEL_API_TICKETING_RECEIVED_FROM', 'KAROSSY'),
            'ticketing_commit_wait_ms' => (int) env('TRAVEL_API_TICKETING_COMMIT_WAIT_MS', 5000),
            'ticketing_error_policy' => env('TRAVEL_API_TICKETING_ERROR_POLICY', 'HALT_ON_INVALID_MINIMUM_CONNECTING_TIME_ERROR'),
            'agency_number'       => env('TRAVEL_API_AGENCY_NUMBER'),
            'agency_state'        => env('TRAVEL_API_AGENCY_STATE', 'Lagos'),
            'hotel_avail_path' => env('TRAVEL_API_HOTEL_AVAIL_PATH', '/v5/get/hotelavail'),
            'hotel_details_path' => env('TRAVEL_API_HOTEL_DETAILS_PATH', '/v5/get/hoteldetails'),
            // Hotel Price Check is a separate v4 CSL operation. It is not
            // nested beneath the v5 GetHotelAvail endpoint.
            'hotel_price_check_path' => env('TRAVEL_API_HOTEL_PRICE_CHECK_PATH', '/v4.0.0/hotel/pricecheck'),
            'hotel_booking_path' => env('TRAVEL_API_HOTEL_BOOKING_PATH', '/v2.5.0/passenger/records?mode=create'),
            'iata_number' => env('TRAVEL_API_IATA_NUMBER'),
            'agency_name' => env('TRAVEL_API_AGENCY_NAME', env('APP_NAME', 'Karossy Travels')),
            'agency_city' => env('TRAVEL_API_AGENCY_CITY', 'Lagos'),
            'agency_country_code' => env('TRAVEL_API_AGENCY_COUNTRY_CODE', 'NG'),
            'agency_street' => env('TRAVEL_API_AGENCY_STREET'),
            'agency_postal_code' => env('TRAVEL_API_AGENCY_POSTAL_CODE'),
            'requestor_id' => env('TRAVEL_API_REQUESTOR_ID', '1'),
            'company_code' => env('TRAVEL_API_COMPANY_CODE', 'TN'),
            'max_itineraries' => (int) env('TRAVEL_API_MAX_ITINERARIES', 50),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
