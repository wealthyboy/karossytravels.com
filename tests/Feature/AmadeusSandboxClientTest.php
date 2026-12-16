<?php

namespace Tests\Feature;

use App\Travel\Amadeus\SandboxClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class AmadeusSandboxClientTest extends TestCase
{
    private function client(array $extra = []): SandboxClient
    {
        return new SandboxClient([...['environment' => 'sandbox', 'client_id' => 'test-key', 'client_secret' => 'test-secret', 'guest_office_id' => 'TESTOFFICE'], ...$extra]);
    }

    public function test_search_and_price_reuse_token_and_preserve_provider_offer(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/security/oauth2/token' => Http::response(['access_token' => 'sandbox-token', 'expires_in' => 1799]),
            '*/shopping/flight-offers' => Http::response(['data' => []]),
            '*/shopping/flight-offers/pricing' => Http::response(['data' => ['flightOffers' => []]]),
        ]);
        $client = $this->client();
        $offer = ['type' => 'flight-offer', 'id' => '1', 'price' => ['total' => '100.00']];
        $client->search(['sources' => ['GDS']]);
        $client->price($offer);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/token')
            && $request['grant_type'] === 'client_credentials' && $request['guest_office_id'] === 'TESTOFFICE');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/flight-offers')
            && $request->hasHeader('X-HTTP-Method-Override', 'GET') && $request->hasHeader('Authorization', 'Bearer sandbox-token'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/pricing') && $request['data']['flightOffers'] === [$offer]);
    }

    public function test_failed_reservation_is_not_retried_and_error_does_not_leak_provider_body(): void
    {
        Http::fake([
            '*/token' => Http::response(['access_token' => 'sandbox-token', 'expires_in' => 1799]),
            '*/booking/flight-orders' => Http::response(['secret' => 'test-secret', 'traveler' => 'Private name'], 500),
        ]);
        try {
            $this->client()->createOrder(['data' => ['type' => 'flight-order']]);
            self::fail('Reservation failure was ignored.');
        } catch (RuntimeException $error) {
            self::assertSame('Amadeus sandbox request failed (HTTP 500).', $error->getMessage());
        }
        Http::assertSentCount(2);
    }

    public function test_production_configuration_cannot_make_requests(): void
    {
        Http::fake();
        try {
            $this->client(['environment' => 'production'])->authenticate();
            self::fail('Production was allowed.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('sandbox testing only', $error->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_supplier_hold_is_blocked_before_authentication(): void
    {
        Http::fake();
        try {
            $this->client()->createOrder(['data' => ['ticketingAgreement' => ['option' => 'DELAY_TO_CANCEL']]]);
            self::fail('Supplier hold was allowed.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('local', $error->getMessage());
        }
        Http::assertNothingSent();
    }
}
