<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Mail\BookingInvoice;
use App\Models\BookingHoldSetting;
use App\Models\CheckoutPaymentAttempt;
use App\Models\HotelOffer;
use App\Models\TravelOffer;
use App\Payments\PaystackService;
use App\Support\PhoneCountryCodes;
use App\Travel\AirOrderService;
use App\Travel\Amadeus\FlightOrderRequestBuilder;
use App\Travel\CheckoutCustomerResolver;
use App\Travel\Exceptions\BookingCreationException;
use App\Travel\FlightRevalidationService;
use App\Travel\HotelOrderService;
use App\Travel\MobileCheckoutService;
use App\Travel\Pricing\ExchangeRateService;
use App\Travel\Pricing\FlightPricePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

final class MobileCheckoutController extends Controller
{
    public function flight(Request $request, TravelOffer $offer, FlightRevalidationService $revalidation, ExchangeRateService $rates, PaystackService $paystack, AirOrderService $orders, CheckoutCustomerResolver $customerResolver, FlightPricePresenter $prices): JsonResponse
    {
        $data = $request->validate($this->flightRules());
        try {
            $validation = $revalidation->revalidate($offer);
            $offer->refresh();
            $currency = $this->currency($request, $offer->currency);
            $presentation = $prices->present($offer, $currency);
            if ($error = $this->conversionError($request, $currency, $presentation['price']['currency'])) {
                return $error;
            }
            if (($validation['price_changed'] ?? false)
                || (isset($data['expected_total_minor']) && (int) $data['expected_total_minor'] !== $presentation['price']['total_minor'])) {
                return response()->json([
                    'message' => 'The fare changed. Please review the updated total before paying.',
                    'error_code' => 'FARE_CHANGED',
                    'data' => ['offer' => ['id' => $offer->id, 'validating_airline' => data_get($offer->fare_summary, 'validating_airline'), 'segments' => $offer->itinerary, ...$presentation, 'refundable' => (bool) data_get($offer->fare_summary, 'refundable', false), 'expires_at' => $offer->expires_at->toIso8601String()]],
                    'meta' => ['api_version' => 'v1', 'request_id' => $request->attributes->get('request_id')],
                ], 409);
            }
            $currency = $presentation['price']['currency'];
            $amount = $presentation['price']['total_minor'];
            $primary = $data['travellers'][0];
            $phone = PhoneCountryCodes::normalize($data['contact']['phone_code'], $data['contact']['phone']);

            if (($data['payment_method'] ?? 'online') === 'hold') {
                return $this->holdFlight($request, $offer->fresh()->load('flightSearch'), $data, $primary, $phone, $presentation['price'], $rates, $orders, $customerResolver);
            }

            if ($offer->provider === 'amadeus_sandbox') {
                return response()->json(['message' => 'Online payment is disabled for sandbox offers.', 'error_code' => 'SANDBOX_PAYMENT_DISABLED'], 422);
            }

            $amadeusOrder = [];
            if ($offer->provider === 'amadeus') {
                if (! config('amadeus.production.sales_enabled')) {
                    return response()->json(['message' => 'Online payment is currently unavailable for this supplier.', 'error_code' => 'SUPPLIER_PAYMENT_UNAVAILABLE'], 422);
                }
                if (! isset($data['expected_total_minor'])) {
                    return response()->json(['message' => 'Confirm the validated fare total before payment.', 'error_code' => 'FARE_TOTAL_REQUIRED'], 422);
                }
                $amadeusOrder = app(FlightOrderRequestBuilder::class)->checkoutPayload(
                    $offer, $data['travellers'], [...$data['contact'], 'phone' => $phone],
                );
            }

            return $this->initialize($request, $paystack, $currency, $amount, strtolower($data['contact']['email']), [
                'travel_offer_id' => $offer->id,
                'checkout_payload' => [
                    'travellers' => $data['travellers'],
                    'customer' => [...$primary, 'email' => strtolower($data['contact']['email']), 'phone' => $phone],
                    ...$amadeusOrder,
                ],
                'booking_type' => 'flight',
            ], $presentation);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'This fare could not be prepared for payment. Please retry or choose another flight.'], 422);
        }
    }

    private function holdFlight(Request $request, TravelOffer $offer, array $data, array $primary, string $phone, array $price, ExchangeRateService $rates, AirOrderService $orders, CheckoutCustomerResolver $customerResolver): JsonResponse
    {
        $currency = $price['currency'];
        if (in_array($offer->provider, ['amadeus', 'amadeus_sandbox'], true)) {
            abort_unless(BookingHoldSetting::current()->enabled, 422, 'Book on hold is unavailable.');
            $contact = ['email' => strtolower($data['contact']['email']), 'phone' => $phone];
            $customer = $customerResolver->transientCustomer($primary, $contact);
            $order = app(\App\Travel\LocalFlightHoldService::class)->create($offer, $customer, $data['travellers'], $contact, $request->user()?->id, $price);

            return ApiResponse::success($request, ['status' => 'pending_payment', 'reference' => $order->reference,
                'order_id' => $order->id, 'booking_type' => 'flight', 'provider_locator' => null, 'seat_reserved' => false,
                'payment_url' => null, 'payment_due_at' => null,
                'price' => ['currency' => $order->currency, 'total_minor' => $order->total_minor],
                'message' => 'Request saved. No seat is reserved; fare and availability must be checked again before payment.'], status: 201);
        }
        $settings = BookingHoldSetting::current();
        $departure = $offer->flightSearch?->departure_date;

        if (! $settings->enabled) {
            return response()->json(['message' => 'Book on Hold is currently unavailable. Please choose Pay Now.'], 422);
        }

        if ($departure && now()->isSameDay($departure)) {
            return response()->json(['message' => 'Book on Hold is unavailable for flights departing today. Please choose Pay Now.'], 422);
        }

        try {
            $email = strtolower($data['contact']['email']);
            $customer = $customerResolver->transientCustomer($primary, ['email' => $email, 'phone' => $phone]);
            $order = $orders->create(
                $offer,
                $customer,
                $data['travellers'],
                addons: [],
                sendConfirmation: false,
                contact: ['email' => $email, 'phone' => $phone],
                ownerUserId: $request->user()?->id,
            );

            $converted = $rates->convertMinor($order->total_minor, $order->currency, $currency);
            $paymentAmount = (int) $converted['amount_minor'];
            $due = now()->addHours(max(1, (int) $settings->timeout_hours));
            if ($departure) {
                $due = $due->min(Carbon::parse($departure)->startOfDay());
            }

            $order->update([
                'status' => 'pending_payment',
                'payment_mode' => 'hold',
                'payment_due_at' => $due,
                'expires_at' => $due,
                'currency' => $currency,
                'subtotal_minor' => $paymentAmount,
                'fees_minor' => 0,
                'total_minor' => $paymentAmount,
            ]);
            $order->payments()->create([
                'gateway' => 'bank_transfer',
                'status' => 'pending',
                'currency' => $currency,
                'amount_minor' => $paymentAmount,
            ]);

            $order = $order->fresh()->load(['bookings.travelOffer.flightSearch']);
            $booking = $order->bookings->firstOrFail();
            $paymentUrl = URL::signedRoute('checkout.hold.pay', ['order' => $order]);

            try {
                Mail::to($email)->send(new BookingInvoice($order, $booking, $settings, $paymentUrl));
            } catch (Throwable $mailException) {
                report($mailException);
            }

            return ApiResponse::success($request, [
                'status' => 'pending_payment',
                'booking_type' => 'flight',
                'order_id' => $order->id,
                'reference' => $order->reference,
                'provider_locator' => $booking->provider_locator,
                'payment_due_at' => $due->toIso8601String(),
                'payment_url' => $paymentUrl,
                'price' => ['currency' => $currency, 'total_minor' => $paymentAmount],
                'message' => 'Your flight is on hold. Complete payment before the deadline.',
            ], status: 201);
        } catch (BookingCreationException $exception) {
            report($exception);

            return response()->json([
                'message' => 'The airline could not place this flight on hold. No payment was taken. Please retry or choose another flight.',
            ], 422);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'The flight could not be placed on hold. Please retry or choose another flight.'], 422);
        }
    }

    public function hotel(Request $request, HotelOffer $offer, HotelOrderService $orders, ExchangeRateService $rates, PaystackService $paystack): JsonResponse
    {
        if ($offer->requiresStaffConfirmation()) {
            return response()->json([
                'message' => 'Send a booking request so our hotel team can confirm the room.',
                'error_code' => 'HOTEL_BOOKING_REQUEST_ONLY',
                'request_url' => route('api.v1.hotels.request', $offer, false),
            ], 422);
        }

        $request->merge(['phone' => PhoneCountryCodes::normalize((string) $request->input('phone_code', '+234'), $request->input('phone'))]);
        $data = $request->validate([
            'currency' => ['nullable', Rule::in(['NGN', 'USD'])],
            'first_name' => ['required', 'string', 'max:80'], 'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:190'], 'phone_code' => ['required', 'regex:/^\+[0-9]{1,4}$/'],
            'phone' => ['required', 'regex:/^\+[0-9]{7,15}$/'], 'special_requests' => ['nullable', 'string', 'max:1000'],
            'terms' => ['accepted'],
        ]);
        try {
            $orders->assertCanCreate($offer);
            $currency = $this->currency($request, $offer->currency);
            $converted = $rates->convertMinor($offer->fresh()->selling_total_minor, $offer->currency, $currency);
            if ($error = $this->conversionError($request, $currency, $converted['currency'])) {
                return $error;
            }
            $amount = $converted['amount_minor'];
            $currency = $converted['currency'];

            return $this->initialize($request, $paystack, $currency, $amount, strtolower($data['email']), [
                'hotel_offer_id' => $offer->id,
                'checkout_payload' => ['customer' => $data, 'special_requests' => $data['special_requests'] ?? null],
                'booking_type' => 'hotel',
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'This room could not be prepared for payment. Please choose another available room.'], 422);
        }
    }

    public function status(Request $request, CheckoutPaymentAttempt $attempt, PaystackService $paystack, MobileCheckoutService $checkout): JsonResponse
    {
        abort_unless(hash_equals((string) $attempt->client_token_hash, hash('sha256', (string) $request->header('X-Checkout-Token'))), 404);
        if ($attempt->order_id) {
            return ApiResponse::success($request, $this->completed($attempt));
        }
        if ($attempt->failure_stage) {
            return ApiResponse::success($request, $this->failed($attempt));
        }

        try {
            $verified = $attempt->gateway_response ?: $paystack->verify($attempt->reference);
            if (data_get($verified, 'status') !== 'success') {
                return ApiResponse::success($request, ['status' => 'pending', 'reference' => $attempt->reference]);
            }
            $checkout->fulfillVerified($attempt, $verified);
            $attempt->refresh();
            if ($attempt->failure_stage) {
                return ApiResponse::success($request, $this->failed($attempt));
            }

            return ApiResponse::success($request, $attempt->order_id ? $this->completed($attempt) : ['status' => 'processing', 'reference' => $attempt->reference]);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::success($request, ['status' => $attempt->status === 'paid' ? 'processing' : 'pending', 'reference' => $attempt->reference]);
        }
    }

    private function failed(CheckoutPaymentAttempt $attempt): array
    {
        return [
            'status' => 'failed',
            'reference' => $attempt->reference,
            'payment_confirmed' => true,
            'message' => 'Your payment was received, but Karossy could not confirm the booking. Do not pay again; keep this reference and contact support.',
        ];
    }

    private function initialize(Request $request, PaystackService $paystack, string $currency, int $amount, string $email, array $context, ?array $presentation = null): JsonResponse
    {
        $token = Str::random(64);
        $reference = ($context['booking_type'] === 'hotel' ? 'KAR-MHT-' : 'KAR-MFL-').Str::upper(Str::random(18));
        $attempt = CheckoutPaymentAttempt::create([
            'travel_offer_id' => $context['travel_offer_id'] ?? null, 'hotel_offer_id' => $context['hotel_offer_id'] ?? null,
            'session_fingerprint' => hash('sha256', $token.'|mobile'), 'client_token_hash' => hash('sha256', $token),
            'reference' => $reference, 'currency' => $currency, 'amount_minor' => $amount, 'email' => $email,
            'addon_ids' => [], 'checkout_payload' => $context['checkout_payload'],
        ]);
        $payment = $paystack->initialize($email, $amount, $currency, $reference, [
            'payment_attempt_id' => $attempt->id, 'booking_type' => $context['booking_type'], 'client_platform' => 'mobile',
        ]);
        $attempt->update(['access_code' => $payment['access_code'] ?? null]);

        return ApiResponse::success($request, [
            'attempt_id' => $attempt->id, 'reference' => $reference, 'client_token' => $token,
            'authorization_url' => $payment['authorization_url'] ?? null,
            'price' => $presentation['price'] ?? ['currency' => $currency, 'total_minor' => $amount], 'promotion' => $presentation['promotion'] ?? null, 'status' => 'pending',
        ], status: 201);
    }

    private function completed(CheckoutPaymentAttempt $attempt): array
    {
        $order = $attempt->order()->with('bookings.tickets')->firstOrFail();
        $booking = $order->bookings->first();
        $tickets = $booking?->tickets->where('status', 'issued')->values();

        return ['status' => 'completed', 'reference' => $order->reference, 'order_id' => $order->id,
            'booking_type' => $booking?->product_type, 'provider_locator' => $booking?->provider_locator,
            ...($booking?->product_type === 'flight' ? [
                'ticket_status' => $tickets->isNotEmpty() ? 'issued' : 'pending',
                'tickets' => $tickets->map(fn ($ticket) => [
                    'number' => $ticket->ticket_number, 'passenger_reference' => $ticket->passenger_reference,
                    'issued_at' => $ticket->issued_at?->toIso8601String(),
                ])->all(),
            ] : []),
            'price' => ['currency' => $order->currency, 'total_minor' => $order->total_minor]];
    }

    private function currency(Request $request, string $fallback): string
    {
        $currency = strtoupper((string) $request->input('currency', $fallback));

        return in_array($currency, ['NGN', 'USD'], true) ? $currency : $fallback;
    }

    private function conversionError(Request $request, string $requestedCurrency, string $actualCurrency): ?JsonResponse
    {
        if ($actualCurrency === $requestedCurrency && in_array($actualCurrency, ['NGN', 'USD'], true)) {
            return null;
        }

        return response()->json([
            'message' => 'Currency conversion is temporarily unavailable. Please retry or choose another display currency before paying.',
            'error_code' => 'CURRENCY_UNAVAILABLE',
            'meta' => ['api_version' => 'v1', 'request_id' => $request->attributes->get('request_id')],
        ], 422);
    }

    private function flightRules(): array
    {
        return [
            'currency' => ['nullable', Rule::in(['NGN', 'USD'])], 'payment_method' => ['nullable', Rule::in(['online', 'hold'])], 'terms' => ['accepted'],
            'expected_total_minor' => ['nullable', 'integer', 'min:0'],
            'travellers' => ['required', 'array', 'min:1', 'max:9'], 'travellers.*.type' => ['required', Rule::in(['ADT', 'CNN', 'INF'])],
            'travellers.*.title' => ['required', Rule::in(['Mr', 'Mrs', 'Ms', 'Miss', 'Dr'])],
            'travellers.*.first_name' => ['required', 'string', 'max:80'], 'travellers.*.last_name' => ['required', 'string', 'max:80'],
            'travellers.*.middle_name' => ['nullable', 'string', 'max:80'],
            'travellers.*.date_of_birth' => ['required', 'date', 'before:today'], 'travellers.*.gender' => ['required', Rule::in(['male', 'female', 'unspecified'])],
            'travellers.*.nationality' => ['required', 'size:2'], 'travellers.*.passport_number' => ['required', 'alpha_num', 'min:5', 'max:30'],
            'travellers.*.passport_country' => ['required', 'size:2'], 'travellers.*.passport_expiry' => ['required', 'date', 'after:today'],
            'contact.email' => ['required', 'email:rfc'], 'contact.phone_code' => ['required', 'regex:/^\+[0-9]{1,4}$/'],
            'contact.phone' => ['required', 'string', 'min:7', 'max:24'],
        ];
    }
}
