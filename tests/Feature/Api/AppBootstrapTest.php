<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AppBootstrapTest extends TestCase
{
    public function test_web_and_mobile_clients_receive_shared_configuration(): void
    {
        $this->getJson('/api/v1/app/bootstrap')
            ->assertOk()
            ->assertHeader('X-Request-ID')
            ->assertJsonPath('data.application.name', 'Karossy Travels')
            ->assertJsonPath('data.application.default_currency', 'NGN')
            ->assertJsonPath('data.features.flights', true)
            ->assertJsonCount(7, 'data.services')
            ->assertJsonPath('meta.api_version', 'v1');
    }

    public function test_mobile_bootstrap_prefers_ip_country_over_the_devices_timezone_hint(): void
    {
        config(['travel.currency.geo_lookup_enabled' => true]);
        Http::fake([
            'https://ipapi.co/197.210.1.10/json/' => Http::response(['country_code' => 'NG']),
            'https://ipapi.co/8.8.8.8/json/' => Http::response(['country_code' => 'US']),
        ]);

        $this->withHeader('X-Client-Platform', 'mobile')
            ->withHeader('X-Country-Code', 'US')
            ->withServerVariables(['REMOTE_ADDR' => '197.210.1.10'])
            ->getJson('/api/v1/app/bootstrap')
            ->assertOk()->assertJsonPath('data.application.default_currency', 'NGN');

        $this->withHeader('X-Country-Code', 'NG')
            ->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
            ->getJson('/api/v1/app/bootstrap')
            ->assertOk()->assertJsonPath('data.application.default_currency', 'USD');

        $this->getJson('/api/v1/app/bootstrap?currency=GBP')
            ->assertOk()->assertJsonPath('data.application.default_currency', 'GBP');
    }
}
