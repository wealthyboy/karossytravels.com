<?php

return [
    // Read through config() so these remain available after config:cache.
    'owner_username' => env('KAROSSY_TEST_SIP_USER'),
    'owner_password' => env('KAROSSY_TEST_SIP_PASSWORD'),
];
