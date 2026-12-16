<?php

namespace Tests\Feature\Api;

use App\Jobs\FulfillAmadeusMobilePayment;
use App\Jobs\FulfillAmadeusWebPayment;
use App\Mail\BookingConfirmation;
use App\Mail\PaymentReceipt;
use App\Models\Booking;
use App\Models\CheckoutPaymentAttempt;
use App\Models\Order;
use App\Models\PricingSetting;
use App\Models\Role;
use App\Models\User;
use App\Travel\FlightTicketingService;
use App\Travel\MobileCheckoutService;
use App\Travel\WebFlightCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AmadeusMobileCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public static function ticketOutcomes(): array
    {
        return ['issued' => [200], 'authority missing' => [400], 'unknown outcome' => [500]];
    }

    #[DataProvider('ticketOutcomes')]
    public function test_mobile_payment_preserves_the_pnr_and_reconciles_ticketing(int $issueStatus): void
    {
        $offer = $this->searchAmadeus($issueStatus);
        $review = $this->getJson('/api/v1/flights/offers/'.$offer['id'])->assertOk();
        $total = $review->json('data.offer.price.total_minor');
        $checkout = $this->postJson('/api/v1/flights/offers/'.$offer['id'].'/checkout', [
            ...$this->passengerInput(), 'expected_total_minor' => $total,
        ])->assertCreated();
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/booking/flight-orders'));
        $attempt = CheckoutPaymentAttempt::findOrFail($checkout->json('data.attempt_id'));
        $response = ['status' => 'success', 'amount' => $total, 'currency' => 'NGN', 'reference' => $attempt->reference];

        $payload = json_encode(['event' => 'charge.success', 'data' => $response]);
        $this->call('POST', '/webhooks/paystack', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, 'paystack-test'),
        ], $payload)->assertOk();
        Queue::assertPushed(FulfillAmadeusMobilePayment::class, fn ($job) => $job->attemptId === $attempt->id);
        (new FulfillAmadeusMobilePayment($attempt->id))->handle(app(MobileCheckoutService::class));

        $statusUrl = '/api/v1/payments/'.$attempt->id.'/status';
        $this->getJson($statusUrl)->assertNotFound();
        $booking = Booking::sole();
        $this->assertSame('mobile_app', $booking->source);
        if ($issueStatus === 200) {
            $this->assertSame('issued', $booking->tickets()->sole()->status, (string) $booking->tickets()->sole()->last_error);
        }
        $this->assertNotNull($booking->assigned_user_id);
        $this->assertDatabaseCount('payments', 1);
        $this->assertArrayNotHasKey('documents', $booking->details['provider_response']['data']['travelers'][0]);
        $status = $this->getJson($statusUrl, ['X-Checkout-Token' => $checkout->json('data.client_token')])
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.provider_locator', 'PNR123')
            ->assertJsonPath('data.ticket_status', $issueStatus === 200 ? 'issued' : 'pending');
        if ($issueStatus === 200) {
            $status->assertJsonPath('data.tickets.0.number', '1251234567890');
        } else {
            $status->assertJsonCount(0, 'data.tickets');
            $this->assertSame('failed', $booking->tickets()->sole()->status);
        }
        // A repeated notification or status poll cannot repeat the PNR write.
        (new FulfillAmadeusMobilePayment($attempt->id))->handle(app(MobileCheckoutService::class));
        if ($issueStatus === 500) {
            try {
                app(FlightTicketingService::class)->issue($booking);
                $this->fail('Issuance should require reconciliation.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('already requested', $exception->getMessage());
            }
        }
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/booking/flight-orders')));
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/issuance')));
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/booking/flight-orders')
            && $request['data']['flightOffers'][0]['price']['total'] === json_decode(
                file_get_contents(base_path('tests/Fixtures/amadeus/search.json')), true,
            )['data'][0]['price']['total']);
    }

    public function test_disabled_sales_still_allows_a_local_unreserved_request(): void
    {
        $offer = $this->searchAmadeus(200);
        config(['amadeus.production.sales_enabled' => false]);
        $url = '/api/v1/flights/offers/'.$offer['id'].'/checkout';
        $this->postJson($url, $this->passengerInput())->assertUnprocessable()
            ->assertJsonPath('error_code', 'SUPPLIER_PAYMENT_UNAVAILABLE');
        $this->postJson($url, [...$this->passengerInput(), 'payment_method' => 'hold'])->assertCreated()
            ->assertJsonPath('data.seat_reserved', false)->assertJsonPath('data.provider_locator', null);
        $this->assertNotNull(Booking::sole()->assigned_user_id);
        $this->assertDatabaseCount('checkout_payment_attempts', 0);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/booking/flight-orders') || str_contains($request->url(), '/transaction/initialize'));
    }

    public function test_partial_amadeus_issuance_response_reconciles_the_remaining_document(): void
    {
        config(['amadeus.production' => [
            'base_url' => 'https://example.travel.amadeus.com', 'client_id' => 'fixture', 'client_secret' => 'fixture', 'sales_enabled' => true,
        ]]);
        $order = Order::create(['reference' => 'TEST-PARTIAL', 'channel' => 'consumer', 'status' => 'confirmed', 'currency' => 'NGN', 'subtotal_minor' => 50000, 'total_minor' => 50000]);
        $order->payments()->create(['gateway' => 'paystack', 'status' => 'paid', 'currency' => 'NGN', 'amount_minor' => 50000]);
        $booking = $order->bookings()->create([
            'product_type' => 'flight', 'provider' => 'amadeus', 'status' => 'confirmed', 'provider_locator' => 'PNR123',
            'details' => ['provider_response' => ['data' => ['id' => 'partial-order', 'travelers' => [
                ['id' => '1', 'name' => ['firstName' => 'First', 'lastName' => 'Traveller']],
                ['id' => '2', 'name' => ['firstName' => 'Second', 'lastName' => 'Traveller']],
            ]]]],
        ]);
        $document = fn (string $traveller, string $number): array => [
            'travelerId' => $traveller, 'documentType' => 'ETICKET', 'documentStatus' => 'ISSUED', 'documentNumber' => $number,
        ];
        Http::preventStrayRequests();
        Http::fake([
            '*/token' => Http::response(['access_token' => 'fixture-token', 'expires_in' => 1799]),
            '*/issuance' => Http::response(['data' => ['tickets' => [$document('1', '1251234567890')]]]),
            '*/partial-order' => Http::sequence()->push(['data' => ['tickets' => []]])
                ->push(['data' => ['tickets' => [$document('2', '1251234567891')]]]),
        ]);
        $ticketing = app(FlightTicketingService::class);
        $this->assertSame(['1251234567890', '1251234567891'], $ticketing->issue($booking)->pluck('ticket_number')->all());
        $this->assertCount(2, $ticketing->issue($booking->fresh()));
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/issuance')));
    }

    public static function webPaymentPaths(): array
    {
        return ['browser callback' => [false], 'webhook before browser returns' => [true]];
    }

    #[DataProvider('webPaymentPaths')]
    public function test_website_uses_the_same_amadeus_offer_and_creates_a_ticket_after_verified_payment(bool $webhookFirst): void
    {
        $this->searchAmadeus(200);
        config([
            'services.travel.flight_provider' => 'amadeus',
            'services.travel.mobile_flight_provider' => null,
            'services.paystack.public_key' => 'pk_test_checkout',
        ]);
        $search = app(\App\Travel\FlightSearchService::class)->search([
            'origin' => 'LOS', 'destination' => 'LHR', 'departure_date' => now()->addWeeks(4)->toDateString(),
            'trip_type' => 'one_way', 'cabin' => 'economy', 'adults' => 1, 'currency' => 'NGN',
            'session_id' => Str::uuid()->toString(),
        ]);
        $this->assertSame('amadeus', $search['provider']);
        $offer = $search['offers'][0]['id'];
        $this->postJson(route('checkout.travellers.store', $offer), $this->passengerInput())->assertOk();
        $payment = $this->postJson(route('checkout.payment.initialize', $offer), ['terms' => true])->assertOk();
        $attempt = CheckoutPaymentAttempt::where('reference', $payment->json('reference'))->sole();
        $gatewayData = [
            'status' => 'success', 'reference' => $attempt->reference,
            'amount' => $attempt->amount_minor, 'currency' => $attempt->currency,
        ];
        if ($webhookFirst) {
            $payload = json_encode(['event' => 'charge.success', 'data' => $gatewayData]);
            $this->call('POST', '/webhooks/paystack', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, 'paystack-test'),
            ], $payload)->assertOk();
            Queue::assertPushed(FulfillAmadeusWebPayment::class, fn ($job) => $job->attemptId === $attempt->id);
            $job = new FulfillAmadeusWebPayment($attempt->id);
            $job->handle(app(WebFlightCheckoutService::class));
            $job->handle(app(WebFlightCheckoutService::class));
            $this->assertSame('completed', $attempt->fresh()->status);
            $this->assertSame('PNR123', Booking::sole()->provider_locator);
        } else {
            $attempt->update(['status' => 'paid', 'verified_at' => now(), 'gateway_response' => $gatewayData]);
        }
        $confirmed = $this->withoutVite()->postJson(route('checkout.payment.verify', $offer), [
            'reference' => $attempt->reference,
        ])->assertCreated()->assertJsonPath('pnr', 'PNR123');
        $this->get($confirmed->json('redirect'))->assertOk()->assertSee('Ticket issued');
        $booking = Booking::sole();
        $this->assertSame('website', $booking->source);
        $this->assertSame('1251234567890', $booking->tickets()->sole()->ticket_number);
        $this->assertDatabaseCount('payments', 1);
        Mail::assertSentCount(2);
        Mail::assertSent(PaymentReceipt::class);
        Mail::assertSent(BookingConfirmation::class, function (BookingConfirmation $mail): bool {
            $mail->assertSeeInHtml('1251234567890');

            return true;
        });
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/booking/flight-orders')));
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/issuance')));
    }

    private function searchAmadeus(int $issueStatus): array
    {
        config([
            'services.travel.provider' => 'travel_api',
            'services.travel.mobile_flight_provider' => 'amadeus',
            'services.paystack.secret_key' => 'paystack-test',
            'amadeus.production' => [
                'base_url' => 'https://example.travel.amadeus.com', 'client_id' => 'fixture', 'client_secret' => 'fixture',
                'sales_enabled' => true, 'contact_address' => ['lines' => ['Example Address'], 'cityName' => 'Lagos', 'countryCode' => 'NG'],
            ],
        ]);
        Mail::fake();
        Queue::fake();
        $handler = User::factory()->create(['account_type' => 'admin', 'status' => 'active']);
        $handler->roles()->attach(Role::firstOrCreate(['name' => 'operations'], ['label' => 'Operations']));
        PricingSetting::updateOrCreate(['product_type' => 'airline'], [
            'enabled' => true, 'markup_type' => 'percentage', 'adjustment_type' => 'markup', 'markup_value' => 10,
        ]);
        $raw = json_decode(file_get_contents(base_path('tests/Fixtures/amadeus/search.json')), true)['data'][0];
        $raw['travelerPricings'][0]['travelerType'] = 'ADULT';
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($raw, $issueStatus) {
            return match (basename($request->url())) {
                'token' => Http::response(['access_token' => 'fixture-token', 'expires_in' => 1799]),
                'flight-offers' => Http::response(['data' => [$raw]]),
                'pricing' => Http::response(['data' => ['flightOffers' => [$raw]]]),
                'initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://example.test/pay']]),
                'flight-orders' => Http::response(['data' => ['id' => 'test-order', 'associatedRecords' => [['reference' => 'PNR123', 'originSystemCode' => '1A']]]], 201),
                'test-order' => Http::response(['data' => ['id' => 'test-order', 'tickets' => []]]),
                'issuance' => Http::response($issueStatus === 200
                    ? ['data' => ['tickets' => [[
                        'travelerId' => '1', 'documentType' => 'ETICKET', 'documentStatus' => 'ISSUED', 'documentNumber' => '1251234567890',
                    ]]]]
                    : ['errors' => [['code' => $issueStatus === 400 ? 9112 : 0]]], $issueStatus),
                default => throw new \LogicException('Unexpected HTTP call.'),
            };
        });
        $search = $this->postJson('/api/v1/flights/search', [
            'origin' => 'LOS', 'destination' => 'LHR', 'departure_date' => now()->addWeeks(4)->toDateString(),
            'trip_type' => 'one_way', 'cabin' => 'economy', 'adults' => 1, 'session_id' => Str::uuid()->toString(),
        ], ['CF-IPCountry' => 'NG'])->assertOk()->assertJsonPath('meta.currency', 'NGN');
        $this->assertGreaterThan(0, $search->json('data.offers.0.price.markup_minor'));
        $this->assertDatabaseHas('travel_offers', ['provider' => 'amadeus']);

        return $search->json('data.offers.0');
    }

    private function passengerInput(): array
    {
        return [
            'terms' => true,
            'travellers' => [[
                'type' => 'ADT', 'title' => 'Ms', 'first_name' => 'Test', 'last_name' => 'Traveller',
                'date_of_birth' => '1990-01-01', 'gender' => 'female', 'nationality' => 'NG',
                'passport_number' => 'TEST123456', 'passport_country' => 'NG', 'passport_expiry' => now()->addYears(4)->toDateString(),
            ]],
            'contact' => ['email' => 'traveller@example.test', 'phone_code' => '+234', 'phone' => '08001234567'],
        ];
    }
}
