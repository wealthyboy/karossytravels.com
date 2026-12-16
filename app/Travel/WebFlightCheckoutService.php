<?php

namespace App\Travel;

use App\Models\Addon;
use App\Models\CheckoutPaymentAttempt;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\TravelOffer;
use App\Support\TravelLogger;
use App\Travel\Exceptions\BookingCreationException;
use App\Travel\Pricing\ExchangeRateService;
use Illuminate\Support\Facades\DB;
use Throwable;

final class WebFlightCheckoutService
{
    public function __construct(
        private readonly AirOrderService $orders,
        private readonly FlightTicketingService $ticketing,
        private readonly CheckoutCustomerResolver $customers,
        private readonly ExchangeRateService $rates,
        private readonly TravelLogger $travelLogger,
    ) {}

    public function claimReservation(CheckoutPaymentAttempt $attempt): bool
    {
        return CheckoutPaymentAttempt::query()->whereKey($attempt->id)
            ->whereNull('order_id')->whereNull('reservation_attempted_at')
            ->update(['reservation_attempted_at' => now()]) === 1;
    }

    public function finalize(TravelOffer $offer, CheckoutPaymentAttempt $attempt, array $checkout, array $gatewayData, string $gateway): Order
    {
        $primary = (array) data_get($checkout, 'travellers.0', []);
        $contact = (array) data_get($checkout, 'contact', []);
        $customer = $attempt->customer_id
            ? Customer::query()->find($attempt->customer_id)
            : $this->customers->transientCustomer($primary, $contact);

        if (! $customer) {
            throw new BookingCreationException(
                'identity',
                'Payment is confirmed, but the account profile linked to this checkout is unavailable. Do not pay again; Karossy support is reviewing it.',
                "Checkout payment attempt {$attempt->id} references missing customer {$attempt->customer_id}.",
            );
        }

        $addons = Addon::query()->whereIn('id', $attempt->addon_ids ?? [])->where('type', 'flight')->where('active', true)->get();
        $paidAddonTotal = $addons->sum(fn (Addon $addon): int => $this->rates->convertMinor($addon->price_cents, $addon->currency, $attempt->currency)['amount_minor']);
        $order = $this->orders->create(
            $offer->fresh(),
            $customer,
            $checkout['travellers'],
            addons: $addons,
            sendConfirmation: false,
            contact: $this->customers->bookingContact($primary, $contact),
            ownerUserId: $attempt->user_id,
            paymentAttempt: $attempt,
        );
        $booking = $order->bookings()->where('product_type', 'flight')->firstOrFail();

        try {
            DB::transaction(function () use ($order, $booking, $paidAddonTotal, $attempt, $gatewayData, $gateway): void {
                $order->update([
                    'currency' => $attempt->currency,
                    'subtotal_minor' => max(0, $attempt->amount_minor - $paidAddonTotal),
                    'fees_minor' => $paidAddonTotal,
                    'total_minor' => $attempt->amount_minor,
                ]);
                $this->recordPayment($attempt, $order, $gatewayData, $gateway);
                $attempt->update([
                    'status' => 'completed',
                    'order_id' => $order->id,
                    'provider_locator' => $booking->provider_locator,
                    'failure_stage' => null,
                    'failure_message' => null,
                ]);
            });
        } catch (Throwable $exception) {
            throw new BookingCreationException(
                'persistence',
                'The airline returned a PNR, but Karossy could not finish saving the booking. Do not pay again; support is reconciling it now.',
                $exception->getMessage(),
                $booking->provider_locator,
                $exception,
            );
        }

        $this->ticketing->issueAfterPayment($booking);
        $this->orders->sendConfirmation($order->fresh());
        $this->orders->sendReceipt($order->fresh());
        $this->travelLogger->record('flight', 'payment', match ($gateway) {
            'demo' => 'local_demo',
            'paystack_callback_test' => 'paystack_test_callback',
            default => 'paystack',
        }, [
            'offer_id' => $offer->id,
            'reference' => $attempt->reference,
        ], [
            'verified' => true,
            'order_id' => $order->id,
            'amount_minor' => $attempt->amount_minor,
            'currency' => $attempt->currency,
        ], [
            'session_id' => $offer->flightSearch()->value('session_id'),
            'offer_id' => $offer->id,
            'order_id' => $order->id,
        ]);

        return $order;
    }

    public function recordPayment(CheckoutPaymentAttempt $attempt, Order $order, array $gatewayData, string $gateway): void
    {
        Payment::query()->firstOrCreate(
            ['gateway_reference' => $attempt->reference],
            [
                'order_id' => $order->id,
                'gateway' => $gateway,
                'status' => in_array($gateway, ['demo', 'paystack_callback_test'], true) ? 'simulated' : 'paid',
                'currency' => $attempt->currency,
                'amount_minor' => $attempt->amount_minor,
                'paid_at' => now(),
                'metadata' => [
                    'channel' => data_get($gatewayData, 'channel'),
                    'transaction_id' => data_get($gatewayData, 'id'),
                ],
            ],
        );
    }
}
