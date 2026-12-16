<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmation;
use App\Mail\PaymentReceipt;
use App\Models\Customer;
use App\Models\CheckoutPaymentAttempt;
use App\Models\HotelOffer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Travel\TravelApi\TravelApiClient;
use App\Travel\TravelApi\TravelApiHotelBookingRequestBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class FrontendHotelSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_search_a_complete_hotel_stay_using_check_in_and_check_out_dates(): void
    {
        $checkIn = now()->addDays(14)->startOfDay();
        $checkOut = now()->addDays(18)->startOfDay();

        $criteria = [
            'destination_code' => 'LOS',
            'destination_label' => 'Lagos, Nigeria',
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkOut->toDateString(),
            'adults' => 2,
            'children' => 0,
            'rooms' => 1,
            'currency' => 'NGN',
            'session_id' => (string) Str::uuid(),
        ];

        $response = $this->get(route('hotels.results', $criteria));

        $response->assertOk()
            ->assertSee('Hotels in Lagos, Nigeria')
            ->assertSee($checkIn->format('M j').' – '.$checkOut->format('M j'))
            ->assertSee('Finding the right stays')
            ->assertSee('class="modal fade public-hotel-search-modal"', false)
            ->assertSee('data-public-picture-loader', false)
            ->assertSee('images/ads/charter-private-jet-traveller.jpg', false)
            ->assertSee('public-flight-loader-image-progress')
            ->assertSee('aria-describedby="publicHotelSearchModalNote"', false)
            ->assertSee(route('hotels.search.store'), false)
            ->assertSee('2 travellers · 1 room')
            ->assertSee('id="inlineHotelSearch"', false)
            ->assertSee('value="Lagos, Nigeria"', false)
            ->assertSee('value="LOS"', false);

        $this->assertDatabaseCount('hotel_searches', 0);

        $search = $this->postJson(route('hotels.search.store'), $criteria);

        $search->assertOk()
            ->assertJsonPath('meta.property_count', 1)
            ->assertJsonPath('meta.offer_count', 1);
        $this->assertStringContainsString('Karossy Grand Hotel', $search->json('data.html'));
        $this->assertStringContainsString('View rooms', $search->json('data.html'));
        $this->assertSame(2, substr_count($search->json('data.html'), 'href="mailto:info@karossytravels.com"'));

        $this->assertDatabaseHas('hotel_searches', [
            'destination_code' => 'LOS',
            'check_in' => $checkIn->toDateTimeString(),
            'check_out' => $checkOut->toDateTimeString(),
            'channel' => 'consumer',
        ]);
        $this->assertDatabaseHas('travel_logs', [
            'product_type' => 'hotel',
            'stage' => 'search',
            'status' => 'success',
        ]);

        $offer = HotelOffer::query()->firstOrFail();
        $this->get(route('hotels.rooms', $offer))
            ->assertOk()
            ->assertSee('Rooms and rates')
            ->assertSee('Deluxe King Room')
            ->assertSee('Best Available Rate')
            ->assertSee('Reserve')
            ->assertSee(route('hotels.checkout', $offer), false);

        $checkout = $this->get(route('hotels.checkout', $offer))
            ->assertOk()
            ->assertSee('Reserve your room')
            ->assertSee('hotel-checkout-sidebar')
            ->assertSee('checkout-summary hotel-checkout-summary')
            ->assertSee('Paystack secure checkout');
        $checkoutDocument = new \DOMDocument;
        @$checkoutDocument->loadHTML('<?xml encoding="UTF-8">'.$checkout->getContent());
        $payLabel = (new \DOMXPath($checkoutDocument))->evaluate('normalize-space(//button[@data-hotel-pay])');
        $this->assertStringStartsWith('Pay ₦', $payLabel);

        Mail::fake();
        config()->set('travel.checkout.demo_payment_enabled', true);
        $payment = $this->postJson(route('hotels.checkout.payment', $offer), [
            'first_name' => 'Ada', 'last_name' => 'Okafor',
            'email' => 'ada@example.com', 'phone' => '+234 800 000 0000',
            'special_requests' => 'A quiet room, please.', 'terms' => '1',
        ]);
        $payment->assertCreated()->assertJsonPath('message', 'Your hotel reservation was created.');
        $recordedAmount = Payment::query()->firstOrFail()->amount_minor;
        $this->assertDatabaseHas('orders', ['currency' => 'NGN', 'total_minor' => $recordedAmount]);
        $this->assertDatabaseHas('payments', ['gateway' => 'demo', 'amount_minor' => $recordedAmount]);
    }

    public function test_logged_in_customer_can_reserve_a_hotel_for_a_different_guest_without_overwriting_their_profile(): void
    {
        Mail::fake();
        config()->set('travel.checkout.demo_payment_enabled', true);

        $user = User::factory()->create([
            'name' => 'Jacob Atam',
            'email' => 'jacob.hotel.owner@example.com',
            'account_type' => 'b2c',
            'status' => 'active',
        ]);
        $ownerCustomer = Customer::create([
            'user_id' => $user->id,
            'first_name' => 'Jacob',
            'last_name' => 'Atam',
            'email' => 'jacob.hotel.owner@example.com',
            'phone' => '+2348000000000',
            'status' => 'active',
        ]);
        $otherUser = User::factory()->create([
            'name' => 'Ada Okafor',
            'email' => 'ada.hotel.contact@example.com',
            'account_type' => 'b2c',
            'status' => 'active',
        ]);
        Customer::create([
            'user_id' => $otherUser->id,
            'first_name' => 'Ada',
            'last_name' => 'Okafor',
            'email' => 'ada.hotel.contact@example.com',
            'phone' => '+2348111111111',
            'status' => 'active',
        ]);
        $this->actingAs($user);

        $criteria = [
            'destination_code' => 'LOS', 'destination_label' => 'Lagos, Nigeria',
            'check_in' => now()->addDays(14)->toDateString(), 'check_out' => now()->addDays(18)->toDateString(),
            'adults' => 2, 'children' => 0, 'rooms' => 1, 'currency' => 'NGN', 'session_id' => (string) Str::uuid(),
        ];
        $this->get(route('hotels.results', $criteria))->assertOk();
        $this->postJson(route('hotels.search.store'), $criteria)->assertOk();
        $offer = HotelOffer::query()->firstOrFail();

        $this->postJson(route('hotels.checkout.payment', $offer), [
            'first_name' => 'Ada', 'last_name' => 'Okafor',
            'email' => 'ada.hotel.contact@example.com', 'phone_code' => '+234', 'phone' => '8111111111',
            'terms' => '1',
        ])->assertCreated()->assertJsonPath('message', 'Your hotel reservation was created.');

        $order = Order::query()->firstOrFail();
        $this->assertSame($user->id, $order->user_id);
        $this->assertSame($ownerCustomer->id, $order->customer_id);
        $this->assertSame('ada.hotel.contact@example.com', data_get($order->customer, 'email'));
        $this->assertSame('jacob.hotel.owner@example.com', CheckoutPaymentAttempt::query()->firstOrFail()->email);
        $this->assertSame('Ada Okafor', data_get($order->bookings()->firstOrFail()->travellers, '0.name'));

        $ownerCustomer->refresh();
        $this->assertSame('Jacob', $ownerCustomer->first_name);
        $this->assertSame('Atam', $ownerCustomer->last_name);
        $this->assertSame('jacob.hotel.owner@example.com', $ownerCustomer->email);

        Mail::assertSent(BookingConfirmation::class, fn (BookingConfirmation $mail): bool =>
            $mail->hasTo('ada.hotel.contact@example.com') && $mail->hasBcc('bookings@achusystems.com'));
        Mail::assertSent(PaymentReceipt::class, fn (PaymentReceipt $mail): bool => $mail->hasTo('jacob.hotel.owner@example.com'));
    }

    public function test_local_paystack_callback_can_finish_a_hotel_booking_without_a_webhook(): void
    {
        Mail::fake();
        config([
            'services.paystack.public_key' => 'pk_test_checkout',
            'services.paystack.secret_key' => null,
            'travel.checkout.demo_payment_enabled' => false,
            'travel.checkout.local_callback_finalization' => true,
        ]);
        $criteria = [
            'destination_code' => 'LOS', 'destination_label' => 'Lagos, Nigeria',
            'check_in' => now()->addDays(14)->toDateString(), 'check_out' => now()->addDays(18)->toDateString(),
            'adults' => 2, 'children' => 0, 'rooms' => 1, 'currency' => 'NGN', 'session_id' => (string) Str::uuid(),
        ];
        $this->get(route('hotels.results', $criteria))->assertOk();
        $this->postJson(route('hotels.search.store'), $criteria)->assertOk();
        $offer = HotelOffer::query()->firstOrFail();

        $initialize = $this->postJson(route('hotels.checkout.payment', $offer), [
            'first_name' => 'Ada', 'last_name' => 'Okafor', 'email' => 'ada.hotel@example.com',
            'phone_code' => '+234', 'phone' => '8000000000', 'terms' => '1',
        ])->assertOk()->assertJsonPath('public_key', 'pk_test_checkout');

        $this->postJson(route('hotels.checkout.verify', $offer), [
            'reference' => $initialize->json('reference'),
            'transaction_id' => '987654321',
        ])->assertCreated()->assertJsonPath('message', 'Your hotel reservation was created.');

        $this->assertDatabaseHas('payments', [
            'gateway' => 'paystack_callback_local',
            'status' => 'paid',
            'gateway_reference' => $initialize->json('reference'),
        ]);
        $this->assertSame('987654321', (string) Payment::query()->firstOrFail()->metadata['transaction_id']);
    }

    public function test_incomplete_supplier_booking_keeps_payment_locked_and_does_not_resell_on_repeat_requests(): void
    {
        Mail::fake();
        Http::preventStrayRequests();
        config([
            'travel.checkout.demo_payment_enabled' => true,
            'services.travel.travel_api.auth_scheme' => 'bearer_token',
            'services.travel.travel_api.access_token' => 'test-token',
            'services.travel.travel_api.environment' => 'cert',
            'services.travel.travel_api.cert_url' => 'https://travel.test',
            'services.travel.travel_api.hotel_price_check_path' => '/v4.0.0/hotel/pricecheck',
            'services.travel.travel_api.hotel_booking_path' => '/v2.5.0/passenger/records?mode=create',
            'services.travel.travel_api.pcc' => 'TEST',
            'services.travel.travel_api.iata_number' => '12345678',
        ]);
        app()->forgetInstance(TravelApiClient::class);
        app()->forgetInstance(TravelApiHotelBookingRequestBuilder::class);
        Http::fake([
            'https://travel.test/v4.0.0/hotel/pricecheck' => Http::response([
                'HotelPriceCheckRS' => ['PriceCheckInfo' => [
                    'BookingKey' => 'BOOK-123',
                    'HotelRateInfo' => ['RateSource' => '100'],
                ]],
            ]),
            'https://travel.test/v2.5.0/passenger/records?mode=create' => Http::response([
                'CreatePassengerNameRecordRS' => ['ApplicationResults' => [
                    'status' => 'Incomplete',
                    'Warning' => [['SystemSpecificResults' => [['Message' => [[
                        'code' => 'WARN.SP.PROVIDER_ERROR',
                        'content' => 'UpdateReservationRQ: NGHP.ERR.0767: Invalid room stay index. (Code: 1)',
                    ]]]]]],
                ]],
            ]),
        ]);
        $criteria = [
            'destination_code' => 'LOS', 'destination_label' => 'Lagos, Nigeria',
            'check_in' => now()->addDays(14)->toDateString(), 'check_out' => now()->addDays(18)->toDateString(),
            'adults' => 2, 'children' => 0, 'rooms' => 1, 'currency' => 'NGN', 'session_id' => (string) Str::uuid(),
        ];
        $this->get(route('hotels.results', $criteria))->assertOk();
        $this->postJson(route('hotels.search.store'), $criteria)->assertOk();
        $offer = HotelOffer::query()->firstOrFail();
        $offer->update(['provider' => 'travel_api']);
        $guest = [
            'first_name' => 'Ada', 'last_name' => 'Okafor', 'email' => 'ada.hotel@example.test',
            'phone_code' => '+234', 'phone' => '8000000000', 'terms' => '1',
        ];

        $response = $this->postJson(route('hotels.checkout.payment', $offer), $guest)
            ->assertStatus(202)
            ->assertJsonPath('error_code', 'HOTEL_RESERVATION_FAILED')
            ->assertJsonPath('payment_confirmed', true)
            ->assertJsonPath('booking_pending', true)
            ->assertJsonPath('payment_locked', true);
        $reference = $response->json('reference');
        $this->assertStringNotContainsString('NGHP.ERR.0767', $response->json('message'));
        $attempt = CheckoutPaymentAttempt::query()->firstOrFail();
        $this->assertSame('paid', $attempt->status);
        $this->assertSame('supplier', $attempt->failure_stage);
        $this->assertStringContainsString('NGHP.ERR.0767', $attempt->failure_message);
        $this->assertNotNull($attempt->reservation_attempted_at);

        $this->postJson(route('hotels.checkout.verify', $offer), ['reference' => $reference])
            ->assertStatus(202)->assertJsonPath('payment_locked', true);
        $this->postJson(route('hotels.checkout.payment', $offer), $guest)
            ->assertStatus(202)->assertJsonPath('reference', $reference);

        $this->assertDatabaseCount('checkout_payment_attempts', 1);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('bookings', 0);
        Http::assertSentCount(3); // Two price checks and exactly one supplier booking.
        Mail::assertNothingSent();
    }

    public function test_signed_hotel_webhook_is_reused_by_the_checkout_callback(): void
    {
        Mail::fake();
        Http::preventStrayRequests();
        config([
            'services.paystack.public_key' => 'pk_test_checkout',
            'services.paystack.secret_key' => 'hotel-webhook-secret',
            'travel.checkout.demo_payment_enabled' => false,
            'travel.checkout.local_callback_finalization' => false,
        ]);
        $criteria = [
            'destination_code' => 'LOS', 'destination_label' => 'Lagos, Nigeria',
            'check_in' => now()->addDays(14)->toDateString(), 'check_out' => now()->addDays(18)->toDateString(),
            'adults' => 2, 'children' => 0, 'rooms' => 1, 'currency' => 'NGN', 'session_id' => (string) Str::uuid(),
        ];
        $this->get(route('hotels.results', $criteria))->assertOk();
        $this->postJson(route('hotels.search.store'), $criteria)->assertOk();
        $offer = HotelOffer::query()->firstOrFail();
        $initialize = $this->postJson(route('hotels.checkout.payment', $offer), [
            'first_name' => 'Ada', 'last_name' => 'Okafor', 'email' => 'ada.webhook.hotel@example.com',
            'phone_code' => '+234', 'phone' => '8000000000', 'terms' => '1',
        ])->assertOk();
        $reference = $initialize->json('reference');
        $gatewayData = [
            'status' => 'success', 'amount' => $initialize->json('amount_minor'),
            'currency' => $initialize->json('currency'), 'reference' => $reference,
            'channel' => 'card', 'id' => 246810,
        ];
        $payload = json_encode(['event' => 'charge.success', 'data' => $gatewayData], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha512', $payload, 'hotel-webhook-secret');

        $this->call('POST', route('webhooks.paystack'), [], [], [], [
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();
        $this->assertDatabaseHas('travel_logs', [
            'product_type' => 'hotel', 'stage' => 'payment_webhook',
            'status' => 'success', 'offer_id' => $offer->id,
        ]);

        $this->postJson(route('hotels.checkout.verify', $offer), ['reference' => $reference])
            ->assertCreated()->assertJsonPath('message', 'Your hotel reservation was created.');
        $this->assertDatabaseHas('payments', ['gateway' => 'paystack', 'gateway_reference' => $reference, 'status' => 'paid']);
    }
}
