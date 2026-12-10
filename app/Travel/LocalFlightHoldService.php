<?php

namespace App\Travel;

use App\Models\CrmActivity;
use App\Models\Customer;
use App\Models\Order;
use App\Models\TravelOffer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Saves a quote request in CRM without contacting an airline or reserving inventory. */
final class LocalFlightHoldService
{
    public function create(TravelOffer $offer, Customer $customer, array $travelers, array $contact, ?int $ownerUserId = null, ?array $quotedPrice = null): Order
    {
        if ($offer->expires_at === null || $offer->expires_at->isPast() || $travelers === []) {
            throw new InvalidArgumentException('Choose a current flight offer and enter the travelers before saving a request.');
        }

        return DB::transaction(function () use ($offer, $customer, $travelers, $contact, $ownerUserId, $quotedPrice): Order {
            $order = Order::create([
                'reference' => 'KAR-'.now()->format('ymd').'-'.Str::upper(Str::random(8)),
                'user_id' => $ownerUserId,
                'customer_id' => $customer->exists ? $customer->id : null,
                'channel' => 'consumer',
                'status' => 'pending_payment',
                'payment_mode' => 'hold',
                'currency' => $quotedPrice['currency'] ?? $offer->currency,
                'subtotal_minor' => $quotedPrice['total_minor'] ?? $offer->selling_total_minor,
                'fees_minor' => 0,
                'total_minor' => $quotedPrice['total_minor'] ?? $offer->selling_total_minor,
                'customer' => $contact,
                // Deadline and email cadence await the approved business rules.
                'payment_due_at' => null,
                'expires_at' => null,
            ]);
            $booking = $order->bookings()->create([
                'travel_offer_id' => $offer->id,
                'product_type' => 'flight',
                'provider' => $offer->provider,
                'provider_locator' => null,
                'status' => 'pending',
                'travellers' => $travelers,
                'booked_at' => null,
                'details' => [
                    'fulfilment' => 'local_request',
                    'seat_reserved' => false,
                    'requires_revalidation_before_payment' => true,
                    'itinerary' => $offer->itinerary,
                    'pricing' => [
                        'supplier_total_minor' => $offer->provider_total_minor,
                        'supplier_currency' => $offer->currency,
                        'markup_minor' => $offer->markup_minor,
                        'markdown_minor' => $offer->markdown_minor,
                        'quoted_total_minor' => $offer->selling_total_minor,
                    ],
                ],
            ]);
            CrmActivity::create([
                'customer_id' => $order->customer_id,
                'booking_id' => $booking->id,
                'actor_user_id' => $ownerUserId,
                'assigned_user_id' => $booking->assigned_user_id,
                'type' => 'note',
                'subject' => 'Local flight request created',
                'body' => 'Payment pending. No airline reservation, PNR or ticket has been created. Fare and availability must be checked before payment.',
                'metadata' => ['reference' => $order->reference, 'assignment' => $booking->assigned_user_id ? 'automatic' : 'unassigned'],
                'occurred_at' => now(),
            ]);

            return $order->load('bookings');
        });
    }
}
