<?php

namespace App\Jobs;

use App\Models\CheckoutPaymentAttempt;
use App\Travel\Exceptions\BookingCreationException;
use App\Travel\WebFlightCheckoutService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class FulfillAmadeusWebPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 80;

    public function __construct(public readonly string $attemptId) {}

    public function handle(WebFlightCheckoutService $checkout): void
    {
        $attempt = CheckoutPaymentAttempt::with('offer')->find($this->attemptId);
        if (! $attempt?->verified_at || $attempt->status !== 'paid' || $attempt->gateway !== 'paystack'
            || $attempt->client_token_hash || $attempt->offer?->provider !== 'amadeus') {
            return;
        }

        $payment = $attempt->gateway_response;
        $details = $attempt->checkout_payload;
        if (data_get($payment, 'status') !== 'success' || (int) data_get($payment, 'amount') !== $attempt->amount_minor
            || strtoupper((string) data_get($payment, 'currency')) !== $attempt->currency
            || data_get($payment, 'reference') !== $attempt->reference
            || empty($details['travellers']) || empty($details['contact']) || empty($details['amadeus_order'])
            || ! $checkout->claimReservation($attempt)) {
            return;
        }

        try {
            $checkout->finalize($attempt->offer, $attempt->refresh(), $details, $payment, 'paystack');
        } catch (Throwable $exception) {
            report($exception);
            // Preserve the verified payment for review without retrying the supplier write.
            CheckoutPaymentAttempt::query()->whereKey($attempt->id)->whereNull('order_id')->update([
                'failure_stage' => $exception instanceof BookingCreationException ? $exception->stage : 'internal',
                'failure_message' => str($exception->getMessage())->limit(5000)->toString(),
                'provider_locator' => $exception instanceof BookingCreationException ? $exception->providerLocator : null,
            ]);
        }
    }
}
