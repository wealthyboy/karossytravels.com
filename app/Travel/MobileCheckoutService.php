<?php

namespace App\Travel;

use App\Models\CheckoutPaymentAttempt;
use App\Models\Customer;
use App\Models\HotelOffer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\TravelOffer;
use App\Travel\Exceptions\BookingCreationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class MobileCheckoutService
{
    public function __construct(
        private readonly AirOrderService $airOrders,
        private readonly HotelOrderService $hotelOrders,
        private readonly FlightTicketingService $ticketing,
    ) {}

    public function fulfillVerified(CheckoutPaymentAttempt $attempt, array $gateway): void
    {
        if (data_get($gateway, 'status') !== 'success'
            || (int) data_get($gateway, 'amount') !== (int) $attempt->amount_minor
            || strtoupper((string) data_get($gateway, 'currency')) !== $attempt->currency
            || (string) data_get($gateway, 'reference') !== $attempt->reference) {
            throw new RuntimeException('Payment details do not match the booking total.');
        }

        $claimed = DB::transaction(function () use ($attempt, $gateway): bool {
            $locked = CheckoutPaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($locked->order_id || $locked->failure_stage || $locked->reservation_attempted_at) {
                return false;
            }
            $locked->update([
                'status' => 'paid',
                'verified_at' => $locked->verified_at ?: now(),
                'gateway_response' => $gateway,
                'reservation_attempted_at' => now(),
            ]);

            return true;
        });
        if (! $claimed) {
            return;
        }
        try {
            $order = $this->complete($attempt->fresh(), $gateway);
        } catch (Throwable $exception) {
            report($exception);
            $attempt->update([
                'status' => 'paid',
                'failure_stage' => $exception instanceof BookingCreationException ? $exception->stage : 'internal',
                'failure_message' => str($exception->getMessage())->limit(5000)->toString(),
                'provider_locator' => $exception instanceof BookingCreationException ? $exception->providerLocator : null,
            ]);

            return;
        }

        $booking = $order->bookings()->firstOrFail();
        if ($booking->product_type === 'flight') {
            if ($booking->provider === 'amadeus') {
                $this->ticketing->issueAfterPayment($booking);
            }
            $this->airOrders->sendConfirmation($order->fresh());
        } else {
            $this->hotelOrders->sendConfirmation($order->fresh());
        }
    }

    private function complete(CheckoutPaymentAttempt $attempt, array $gateway): Order
    {
        if ($attempt->order_id && ($order = Order::find($attempt->order_id))) {
            return $order;
        }

        return DB::transaction(function () use ($attempt, $gateway): Order {
            $attempt->refresh();
            if ($attempt->order_id && ($order = Order::find($attempt->order_id))) {
                return $order;
            }
            $payload = $attempt->checkout_payload ?? [];
            $customer = $this->customer((array) ($payload['customer'] ?? []));
            if ($attempt->travel_offer_id) {
                $offer = TravelOffer::findOrFail($attempt->travel_offer_id);
                $order = $this->airOrders->create($offer, $customer, (array) ($payload['travellers'] ?? []),
                    sendConfirmation: false, paymentAttempt: $attempt);
            } else {
                $offer = HotelOffer::findOrFail($attempt->hotel_offer_id);
                $order = $this->hotelOrders->create($offer, $customer, specialRequests: $payload['special_requests'] ?? null, sendConfirmation: false);
            }
            $order->update(['currency' => $attempt->currency, 'subtotal_minor' => $attempt->amount_minor, 'fees_minor' => 0, 'total_minor' => $attempt->amount_minor]);
            Payment::create([
                'order_id' => $order->id, 'gateway' => 'paystack', 'gateway_reference' => $attempt->reference,
                'status' => 'paid', 'currency' => $attempt->currency, 'amount_minor' => $attempt->amount_minor, 'paid_at' => now(),
                'metadata' => ['channel' => data_get($gateway, 'channel'), 'transaction_id' => data_get($gateway, 'id'), 'source' => 'mobile'],
            ]);
            $attempt->update([
                'status' => 'completed',
                'order_id' => $order->id,
                'provider_locator' => $order->bookings()->first()?->provider_locator,
            ]);

            return $order;
        });
    }

    private function customer(array $data): Customer
    {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $customer = Customer::where('email', $email)->first() ?? new Customer;
        $customer->fill([
            'first_name' => $data['first_name'] ?? '', 'last_name' => $data['last_name'] ?? '', 'email' => $email,
            'phone' => $data['phone'] ?? '', 'title' => $data['title'] ?? null, 'date_of_birth' => $data['date_of_birth'] ?? null,
            'gender' => $data['gender'] ?? null, 'nationality' => $data['nationality'] ?? null,
            'passport_number' => $data['passport_number'] ?? null, 'passport_country' => $data['passport_country'] ?? null,
            'passport_expires_at' => $data['passport_expiry'] ?? null, 'status' => 'active',
        ])->save();

        return $customer;
    }
}
