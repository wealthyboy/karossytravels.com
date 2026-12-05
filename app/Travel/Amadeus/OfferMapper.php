<?php

namespace App\Travel\Amadeus;

use DateInterval;
use InvalidArgumentException;

final class OfferMapper
{
    public function map(array $offer): array
    {
        $currency = strtoupper((string) data_get($offer, 'price.currency'));
        // The current Karossy pricing ledger uses two-decimal currencies.
        if (! in_array($currency, ['NGN', 'USD', 'GBP', 'EUR', 'CAD', 'ZAR', 'AED'], true)) {
            throw new InvalidArgumentException('Unsupported flight offer currency.');
        }
        $total = $this->minor(data_get($offer, 'price.grandTotal', data_get($offer, 'price.total')));
        $base = $this->minor(data_get($offer, 'price.base'));
        $segments = [];
        $fares = collect(data_get($offer, 'travelerPricings.0.fareDetailsBySegment', []))->keyBy('segmentId');
        foreach ($offer['itineraries'] ?? [] as $leg => $itinerary) {
            foreach ($itinerary['segments'] ?? [] as $segment) {
                $fare = $fares->get($segment['id'] ?? '', []);
                $duration = new DateInterval($segment['duration'] ?? 'PT0M');
                $segments[] = [
                    'leg_index' => $leg,
                    'origin' => data_get($segment, 'departure.iataCode'),
                    'destination' => data_get($segment, 'arrival.iataCode'),
                    // Amadeus supplies local airport timestamps. Do not invent UTC offsets.
                    'departure_at' => data_get($segment, 'departure.at'),
                    'arrival_at' => data_get($segment, 'arrival.at'),
                    'flight_number' => ($segment['carrierCode'] ?? '').($segment['number'] ?? ''),
                    'marketing_airline' => $segment['carrierCode'] ?? '',
                    'operating_airline' => data_get($segment, 'operating.carrierCode', $segment['carrierCode'] ?? ''),
                    'equipment' => data_get($segment, 'aircraft.code'),
                    'duration_minutes' => $duration->d * 1440 + $duration->h * 60 + $duration->i,
                    'stops' => $segment['numberOfStops'] ?? 0,
                    'booking_code' => $fare['class'] ?? null,
                    'fare_basis_code' => $fare['fareBasis'] ?? null,
                    'cabin' => strtolower($fare['cabin'] ?? 'economy'),
                    'seats_available' => $offer['numberOfBookableSeats'] ?? null,
                    'checked_baggage_pieces' => data_get($fare, 'includedCheckedBags.quantity'),
                ];
            }
        }
        if (empty($offer['id']) || $segments === [] || $total <= 0 || $base > $total) {
            throw new InvalidArgumentException('Invalid Amadeus flight offer.');
        }

        return [
            'provider_reference' => (string) $offer['id'],
            'validating_airline' => data_get($offer, 'validatingAirlineCodes.0', ''),
            'segments' => $segments,
            'price' => ['currency' => $currency, 'base_minor' => $base, 'taxes_minor' => $total - $base, 'total_minor' => $total],
            'refundable' => false,
            'provider_payload' => $offer,
        ];
    }

    private function minor(mixed $amount): int
    {
        if (! is_string($amount) || ! preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
            throw new InvalidArgumentException('Invalid Amadeus monetary amount.');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        if (strlen($whole) > 12) {
            throw new InvalidArgumentException('Flight amount exceeds supported range.');
        }

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
