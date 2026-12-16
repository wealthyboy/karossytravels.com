<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CurrencySetting;
use App\Models\PricingSetting;
use App\Models\TravelOffer;
use App\Travel\FlightSearchService;
use App\Travel\FlightRevalidationService;
use App\Travel\LocalFlightHoldService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AmadeusSearchFlowTest extends TestCase
{
    use RefreshDatabase;

    public static function adjustments(): array
    {
        return [["markup"], ["markdown"]];
    }

    public function test_public_results_include_catalog_and_supplier_airline_names(): void
    {
        config([
            'services.travel.provider' => 'amadeus_sandbox',
            'amadeus' => ['environment' => 'sandbox', 'client_id' => 'test', 'client_secret' => 'test'],
        ]);
        $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/amadeus/search.json')), true);
        $raw = $fixture['data'][0];
        $raw['validatingAirlineCodes'] = ['UN'];
        $raw['itineraries'][0]['segments'][0]['carrierCode'] = 'QI';
        $raw['itineraries'][0]['segments'][0]['operating']['carrierCode'] = 'KP';
        Http::preventStrayRequests();
        Http::fake([
            '*/security/oauth2/token' => Http::response(['access_token' => 'token', 'expires_in' => 1799]),
            '*/v2/shopping/flight-offers' => Http::response([
                'data' => [$raw],
                'dictionaries' => ['carriers' => ['KP' => 'ASKY Airlines', 'UA' => 'United Airlines']],
            ]),
        ]);

        $this->postJson(route('flights.search.store'), [
            'origin' => 'LOS', 'destination' => 'LHR', 'departure_date' => now()->addWeek()->toDateString(),
            'trip_type' => 'one_way', 'cabin' => 'economy', 'adults' => 1, 'children' => 0, 'infants' => 0,
            'currency' => 'NGN', 'session_id' => '00000000-0000-4000-8000-000000000001',
        ])->assertOk()
            ->assertJsonPath('data.airline_names.UN', 'United Nigeria Airlines')
            ->assertJsonPath('data.airline_names.QI', 'Ibom Air')
            ->assertJsonPath('data.airline_names.KP', 'ASKY Airlines')
            ->assertJsonMissingPath('data.airline_names.UA')
            ->assertJsonPath('data.offers.0.validating_airline', 'UN')
            ->assertJsonPath('data.offers.0.segments.0.marketing_airline', 'QI');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider("adjustments")]
    public function test_search_revalidation_and_local_request_preserve_supplier_price(string $adjustment): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'services.travel.provider' => 'amadeus_sandbox',
            'amadeus' => ['environment' => 'sandbox', 'client_id' => 'test', 'client_secret' => 'test']]);
        $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/amadeus/search.json')), true);
        $raw = $fixture['data'][0];
        $raw['price'] = ['currency' => 'USD', 'total' => '500.00', 'grandTotal' => '500.00', 'base' => '400.00'];
        $raw['travelerPricings'][0]['price'] = ['currency' => 'USD', 'total' => '500.00', 'base' => '400.00'];
        CurrencySetting::where('code', 'NGN')->update(['enabled' => true, 'manual_rate' => 1500, 'adjustment_type' => 'none']);
        Cache::put('travel:exchange-rates:USD', ['NGN' => 1300], now()->addHour());
        Http::preventStrayRequests();
        Http::fake([
            '*/security/oauth2/token' => Http::response(['access_token' => 'token', 'expires_in' => 1799]),
            '*/v2/shopping/flight-offers' => Http::response(['data' => [$raw]]),
            '*/flight-offers/pricing' => Http::response(['data' => ['flightOffers' => [$raw]]]),
        ]);
        PricingSetting::updateOrCreate(['product_type' => 'airline'], [ 'enabled' => true, 'markup_type' => 'percentage', 'adjustment_type' => $adjustment, 'markup_value' => 10]);
        $result = app(FlightSearchService::class)->search([
            'origin' => 'LOS', 'destination' => 'LHR', 'departure_date' => '2027-01-20',
            'trip_type' => 'one_way', 'cabin' => 'economy', 'adults' => 1, 'children' => 0, 'infants' => 0,
            'currency' => 'NGN', 'session_id' => '00000000-0000-4000-8000-000000000001',
        ]);
        $offer = TravelOffer::findOrFail($result['offers'][0]['id']);
        self::assertSame('amadeus_sandbox', $result['provider']);
        self::assertSame('USD', $offer->currency);
        self::assertSame('NGN', $result['offers'][0]['price']['currency']);
        self::assertSame($offer->selling_total_minor * 1500, $result['offers'][0]['price']['total_minor']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/shopping/flight-offers') && $request['currencyCode'] === 'USD');
        self::assertSame($raw, $offer->provider_payload);
        self::assertArrayNotHasKey('provider_payload', $offer->toArray());
        self::assertNotSame(json_encode($raw), $offer->getRawOriginal('provider_payload'));
        self::assertSame($adjustment === 'markup' ? (int) ceil($offer->provider_total_minor * .1) : 0, $offer->markup_minor);
        self::assertSame($adjustment === 'markdown' ? (int) floor($offer->provider_total_minor * .1) : 0, $offer->markdown_minor);
        self::assertSame($offer->provider_total_minor + $offer->markup_minor - $offer->markdown_minor, $offer->selling_total_minor);
        $validation = app(FlightRevalidationService::class)->revalidate($offer);
        self::assertTrue($validation['available']);
        self::assertFalse($validation['price_changed']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/pricing') && $request['data']['flightOffers'][0] === $raw);
        $order = app(LocalFlightHoldService::class)->create($offer->fresh(), new Customer, [['first_name' => 'Test']], ['email' => 'test@example.com']);
        self::assertNull($order->bookings->sole()->provider_locator);
        self::assertSame($offer->selling_total_minor, $order->total_minor);
        $checkout = ['travellers' => [['first_name' => 'Test', 'last_name' => 'Traveler']], 'contact' => ['email' => 'test@example.com', 'phone' => '+2348000000000']];
        $saved = $this->withSession(["flight_checkout.{$offer->id}" => $checkout])
            ->postJson(route('checkout.payment.initialize', $offer), ['terms' => 1, 'payment_method' => 'hold'])
            ->assertCreated()->assertJsonPath('seat_reserved', false);
        $this->withoutVite()->get($saved->json('redirect'))->assertOk()
            ->assertSee('Flight request saved')->assertSee('No seat is reserved');
        $this->withSession(["flight_checkout.{$offer->id}" => $checkout])
            ->postJson(route('checkout.payment.initialize', $offer), ['terms' => 1, 'payment_method' => 'online'])
            ->assertStatus(422)->assertJsonPath('error_code', 'SANDBOX_PAYMENT_DISABLED');
        Http::assertSentCount(3);
    }
}
