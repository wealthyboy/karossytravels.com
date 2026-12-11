<?php

namespace App\Travel\Amadeus;

use InvalidArgumentException;

final class SearchRequestBuilder
{
    public function build(array $criteria): array
    {
        $legs = ($criteria['trip_type'] ?? '') === 'multi_city' ? ($criteria['segments'] ?? []) : [[
            'origin' => $criteria['origin'], 'destination' => $criteria['destination'], 'departure_date' => $criteria['departure_date'],
        ]];
        if (($criteria['trip_type'] ?? '') === 'round_trip') {
            $legs[] = ['origin' => $criteria['destination'], 'destination' => $criteria['origin'], 'departure_date' => $criteria['return_date']];
        }
        $adults = (int) ($criteria['adults'] ?? 1);
        $children = (int) ($criteria['children'] ?? 0);
        $infants = (int) ($criteria['infants'] ?? 0);
        if ($legs === [] || count($legs) > 6 || $adults < 1 || $children < 0 || $infants < 0 || $adults + $children > 9 || $infants > $adults) {
            throw new InvalidArgumentException('Unsupported flight search passenger or itinerary count.');
        }
        $travelers = [];
        foreach (['ADULT' => $adults, 'CHILD' => $children, 'HELD_INFANT' => $infants] as $type => $count) {
            for ($i = 0; $i < $count; $i++) {
                $traveler = ['id' => (string) (count($travelers) + 1), 'travelerType' => $type, 'fareOptions' => ['STANDARD']];
                if ($type === 'HELD_INFANT') {
                    $traveler['associatedAdultId'] = (string) ($i + 1);
                }
                $travelers[] = $traveler;
            }
        }
        $destinations = [];
        foreach ($legs as $index => $leg) {
            $destinations[] = ['id' => (string) ($index + 1), 'originLocationCode' => strtoupper($leg['origin']),
                'destinationLocationCode' => strtoupper($leg['destination']), 'departureDateTimeRange' => ['date' => $leg['departure_date']]];
        }
        $cabin = strtoupper($criteria['cabin'] ?? 'ECONOMY');
        if (! in_array($cabin, ['ECONOMY', 'PREMIUM_ECONOMY', 'BUSINESS', 'FIRST'], true)) {
            throw new InvalidArgumentException('Unsupported cabin.');
        }

        return [
            'currencyCode' => strtoupper($criteria['currency'] ?? 'NGN'),
            'originDestinations' => $destinations,
            'travelers' => $travelers,
            'sources' => ['GDS'],
            'searchCriteria' => [
                'flightFilters' => [
                    'cabinRestrictions' => [[
                        'cabin' => $cabin,
                        'coverage' => 'MOST_SEGMENTS',
                        'originDestinationIds' => array_column($destinations, 'id'),
                    ]],
                ],
            ],
        ];
    }
}
