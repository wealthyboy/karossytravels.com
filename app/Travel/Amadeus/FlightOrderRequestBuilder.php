<?php

namespace App\Travel\Amadeus;

use InvalidArgumentException;

/** Builds Enterprise Flight Create Orders 1.19 payloads from provider-priced data. */
final class FlightOrderRequestBuilder
{
    public function build(array $pricedOffer, array $travelers, array $contacts, ?int $holdDays = null): array
    {
        if ($holdDays !== null) {
            throw new InvalidArgumentException('Book on hold is a local request; do not create an Amadeus reservation.');
        }
        if (($pricedOffer['type'] ?? null) !== 'flight-offer'
            || empty($pricedOffer['id']) || empty($pricedOffer['itineraries'])
            || empty($pricedOffer['price']['currency']) || ! isset($pricedOffer['price']['total'])
            || empty($pricedOffer['travelerPricings']) || $travelers === [] || $contacts === []) {
            throw new InvalidArgumentException('A validated Amadeus offer, travelers and contacts are required.');
        }

        $offerIds = array_map('strval', array_column($pricedOffer['travelerPricings'], 'travelerId'));
        $travelerIds = array_map('strval', array_column($travelers, 'id'));
        sort($offerIds);
        sort($travelerIds);
        if (count($travelerIds) !== count($travelers) || count(array_unique($travelerIds)) !== count($travelerIds)
            || in_array('', $travelerIds, true) || $offerIds !== $travelerIds) {
            throw new InvalidArgumentException('Travelers must match the validated offer traveler IDs.');
        }

        // The provider offer is preserved, including fare and ancillary pricing.
        // Karossy selling-price adjustments belong in the local order ledger.
        $data = [
            'type' => 'flight-order',
            'flightOffers' => [$pricedOffer],
            'travelers' => array_values($travelers),
            'contacts' => array_values($contacts),
        ];
        return ['data' => $data];
    }
}
