<?php

namespace Tests\Feature;

use App\Models\CurrencySetting;
use App\Models\HotelOffer;
use App\Models\PricingSetting;
use App\Models\ServiceEnquiry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AmadeusHotelSearchTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('adjustments')]
    public function test_amadeus_rates_are_priced_in_display_currency_and_booked_by_request(string $adjustment, int $sellingTotal): void
    {
        $this->withoutVite();
        config([
            'services.travel.hotel_provider' => 'amadeus',
            'amadeus.production' => ['base_url' => 'https://travel.api.amadeus.com', 'client_id' => 'test', 'client_secret' => 'test'],
        ]);
        PricingSetting::where('product_type', 'hotel')->update([
            'enabled' => true, 'markup_type' => 'percentage', 'adjustment_type' => $adjustment, 'markup_value' => 10,
        ]);
        CurrencySetting::where('code', 'NGN')->update(['enabled' => true, 'manual_rate' => 1500, 'adjustment_type' => 'none']);
        Cache::put('travel:exchange-rates:USD', ['NGN' => 1300], now()->addHour());
        Mail::fake();
        Http::preventStrayRequests();

        $hotels = array_map(fn ($i) => ['hotelId' => sprintf('MCLON%03d', $i), 'name' => 'Hotel '.$i], range(1, 21));
        Http::fake([
            '*/security/oauth2/token' => Http::response(['access_token' => 'token', 'expires_in' => 1799]),
            '*/locations/hotels/by-city*' => Http::response(['data' => $hotels]),
            '*/shopping/hotel-offers*' => function (Request $request) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
                if ($query['hotelIds'] !== 'MCLON021') {
                    self::assertCount(20, explode(',', $query['hotelIds']));

                    return Http::response(['errors' => [['code' => 3664]]], 400);
                }
                self::assertSame('USD', $query['currency']);
                self::assertSame('2', $query['adults']);
                self::assertSame('2', $query['roomQuantity']);

                return Http::response(['data' => [[
                    'hotel' => ['hotelId' => 'MCLON021'],
                    'available' => true,
                    'offers' => [[
                        'id' => 'supplier-rate-id', 'roomQuantity' => '2',
                        'room' => ['typeEstimated' => ['category' => 'DELUXE_ROOM']],
                        'price' => ['currency' => 'USD', 'total' => '100.00'],
                    ]],
                ]]]);
            },
        ]);

        $criteria = [
            'destination_code' => 'LHR', 'destination_label' => 'London, United Kingdom',
            'check_in' => today()->addWeek()->toDateString(), 'check_out' => today()->addWeek()->addDays(2)->toDateString(),
            'adults' => 4, 'rooms' => 2, 'currency' => 'NGN', 'session_id' => (string) Str::uuid(),
        ];

        $search = $this->withHeaders(['X-Client-Platform' => 'mobile', 'CF-IPCountry' => 'NG'])
            ->postJson(route('api.v1.hotels.search'), $criteria)
            ->assertOk()->assertJsonPath('meta.offer_count', 1)
            ->assertJsonPath('data.offers.0.booking_mode', 'request')
            ->assertJsonPath('data.offers.0.price.currency', 'NGN')
            ->assertJsonPath('data.offers.0.price.total_minor', $sellingTotal * 1500)
            ->assertJsonMissingPath('data.offers.0.rate_key');

        $offer = HotelOffer::findOrFail($search->json('data.offers.0.id'));
        self::assertSame('amadeus', $offer->provider);
        self::assertSame('supplier-rate-id', $offer->rate_key);
        self::assertSame('USD', $offer->currency);
        self::assertSame(20000, $offer->provider_total_minor);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/by-city?cityCode=LON'));

        $this->getJson(route('api.v1.hotels.offers.rooms', $offer))
            ->assertOk()->assertJsonPath('data.rooms.0.booking_mode', 'request')
            ->assertJsonPath('data.rooms.0.price.nightly_minor', (int) ($sellingTotal * 1500 / 2));
        $this->get(route('hotels.rooms', $offer))->assertOk()->assertSee('Request room');
        $this->get(route('hotels.checkout', $offer))->assertOk()->assertSee('Send booking request');
        $this->postJson(route('api.v1.hotels.checkout', $offer))->assertUnprocessable()
            ->assertJsonPath('error_code', 'HOTEL_BOOKING_REQUEST_ONLY');
        $this->postJson(route('hotels.checkout.payment', $offer))->assertUnprocessable()
            ->assertJsonPath('error_code', 'HOTEL_BOOKING_REQUEST_ONLY');

        $contact = ['full_name' => 'Test Guest', 'email' => 'guest@example.com', 'phone' => '+2348000000000'];
        $this->postJson($search->json('data.offers.0.request_url'), $contact)
            ->assertCreated()->assertJsonPath('data.reference', fn (string $reference) => str_starts_with($reference, 'KHR-'));
        $enquiry = ServiceEnquiry::sole();
        self::assertSame('hotel_booking', $enquiry->type);
        self::assertSame($offer->id, $enquiry->details['karossy_offer_id']);
        self::assertSame('Hotel 21', $enquiry->details['hotel']);

        $response = $this->post(route('hotels.request', $offer), $contact)->assertRedirect(route('hotels.checkout', $offer));
        $this->get($response->headers->get('location'))->assertOk()->assertSee('Request received.');
        $this->assertDatabaseCount('checkout_payment_attempts', 0);
        $this->assertDatabaseCount('orders', 0);
        Http::assertSentCount(4);

        $this->postJson(route('api.v1.hotels.search'), [...$criteria, 'children' => 2, 'children_ages' => [3, 8]])
            ->assertUnprocessable()->assertJsonValidationErrors('children');
        $offer->update(['expires_at' => now()->subMinute()]);
        $this->postJson(route('api.v1.hotels.request', $offer), $contact)->assertGone();
        $this->assertDatabaseCount('service_enquiries', 2);
    }

    public static function adjustments(): array
    {
        return ['markup' => ['markup', 22000], 'markdown' => ['markdown', 18000]];
    }
}
