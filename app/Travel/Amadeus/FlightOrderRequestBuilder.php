<?php

namespace App\Travel\Amadeus;

use App\Models\TravelOffer;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** Builds Enterprise Flight Create Orders 1.19 payloads from provider-priced data. */
final class FlightOrderRequestBuilder
{
    public function checkoutPayload(TravelOffer $offer, array $passengers, array $contact): array
    {
        return [
            'amadeus_order' => $this->forCheckout(
                $offer->provider_payload ?? [], $passengers,
                strtolower($contact['email']), $contact['phone'], $contact['phone_code'],
                (array) config('amadeus.production.contact_address'),
            ),
            'amadeus_validated_at' => $offer->last_validated_at->toIso8601String(),
        ];
    }

    private function forCheckout(array $offer, array $passengers, string $email, string $phone, string $phoneCode, array $address): array
    {
        if (($offer['instantTicketingRequired'] ?? false) || ($offer['paymentCardRequired'] ?? false)) {
            throw new InvalidArgumentException('This fare requires a different airline payment workflow.');
        }
        $address['lines'] = array_values(array_filter($address['lines'] ?? []));
        if (empty($address['lines']) || empty($address['cityName']) || ! preg_match('/^[A-Z]{2}$/D', (string) ($address['countryCode'] ?? ''))) {
            throw new InvalidArgumentException('The Amadeus booking office contact address is incomplete.');
        }
        $nationalNumber = substr($phone, strlen($phoneCode));
        if (! str_starts_with($phone, $phoneCode) || ! preg_match('/^[0-9]{4,15}$/D', $nationalNumber)) {
            throw new InvalidArgumentException('Enter a phone number with its international dialling code.');
        }

        $byType = collect($passengers)->groupBy('type')->map(fn ($group) => $group->values());
        $types = ['ADULT' => 'ADT', 'CHILD' => 'CNN', 'HELD_INFANT' => 'INF', 'SEATED_INFANT' => 'INF'];
        $travelers = [];
        foreach ($offer['travelerPricings'] ?? [] as $pricing) {
            $type = $types[$pricing['travelerType'] ?? ''] ?? '';
            $passenger = $byType->get($type)?->shift();
            if (! $passenger) {
                throw new InvalidArgumentException('The travellers do not match the Amadeus fare.');
            }
            $traveler = [
                'id' => (string) $pricing['travelerId'],
                'dateOfBirth' => Carbon::parse($passenger['date_of_birth'])->toDateString(),
                'gender' => strtoupper($passenger['gender']),
                'name' => array_filter([
                    'firstName' => $passenger['first_name'],
                    'middleName' => $passenger['middle_name'] ?? null,
                    'lastName' => $passenger['last_name'],
                ]),
            ];
            if (! empty($passenger['passport_number'])) {
                $traveler['documents'] = [[
                    'documentType' => 'PASSPORT',
                    'number' => $passenger['passport_number'],
                    'expiryDate' => Carbon::parse($passenger['passport_expiry'])->toDateString(),
                    'issuanceCountry' => strtoupper($passenger['passport_country']),
                    'nationality' => strtoupper($passenger['nationality']),
                    'holder' => true,
                ]];
            }
            $travelers[] = $traveler;
        }
        if (count($travelers) !== count($passengers)) {
            throw new InvalidArgumentException('The travellers do not match the Amadeus fare.');
        }

        return $this->build($offer, $travelers, [[
            'purpose' => 'STANDARD',
            'addresseeName' => $travelers[0]['name'] ?? [],
            'address' => array_filter($address),
            'emailAddress' => $email,
            'phones' => [[
                'deviceType' => 'MOBILE',
                'countryCallingCode' => ltrim($phoneCode, '+'),
                'number' => $nationalNumber,
            ]],
        ]]);
    }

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
