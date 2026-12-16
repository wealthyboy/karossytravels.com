<?php

namespace App\Jobs;

use App\Models\CheckoutPaymentAttempt;
use App\Travel\MobileCheckoutService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class FulfillAmadeusMobilePayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 80;

    public function __construct(public readonly string $attemptId) {}

    public function handle(MobileCheckoutService $checkout): void
    {
        $attempt = CheckoutPaymentAttempt::find($this->attemptId);
        if ($attempt?->verified_at && $attempt->gateway_response && ! $attempt->order_id) {
            $checkout->fulfillVerified($attempt, $attempt->gateway_response);
        }
    }
}
