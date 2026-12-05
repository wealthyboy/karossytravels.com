<?php

use App\Travel\Amadeus\SandboxClient;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$env = parse_ini_file(__DIR__.'/../../.env.amadeus-sandbox', false, INI_SCANNER_RAW);
$client = new SandboxClient([
    'environment' => 'sandbox',
    'client_id' => $env['AMADEUS_CLIENT_ID'],
    'client_secret' => $env['AMADEUS_CLIENT_SECRET'],
    'guest_office_id' => $env['AMADEUS_GUEST_OFFICE_ID'],
]);
$query = json_decode(file_get_contents(__DIR__.'/../../storage/app/amadeus-sandbox/search-request.json'), true, flags: JSON_THROW_ON_ERROR);
$response = $client->search($query);
$offer = $response['data'][0] ?? throw new RuntimeException('No sandbox offers returned.');
$priced = $client->price($offer);
echo json_encode(['php_client' => true, 'search_offers' => count($response['data']), 'validated_offers' => count($priced['data']['flightOffers'] ?? [])]).PHP_EOL;
