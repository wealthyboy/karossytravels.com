<?php

namespace App\Travel\Providers;

use App\Travel\Amadeus\EnterpriseClient;
use App\Travel\Contracts\HotelProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class AmadeusHotelProvider implements HotelProvider
{
    private const METRO_CODES = [
        'LCY' => 'LON', 'LGW' => 'LON', 'LHR' => 'LON', 'LTN' => 'LON', 'STN' => 'LON',
        'CDG' => 'PAR', 'ORY' => 'PAR',
        'EWR' => 'NYC', 'JFK' => 'NYC', 'LGA' => 'NYC',
        'HND' => 'TYO', 'NRT' => 'TYO',
    ];

    public function __construct(private readonly EnterpriseClient $client) {}

    public function name(): string
    {
        return 'amadeus';
    }

    public function search(array $criteria): array
    {
        $destinationCode = $criteria['destination_code'];
        $hotels = collect($this->client->hotelsByCity(self::METRO_CODES[$destinationCode] ?? $destinationCode))
            ->filter(fn (array $hotel) => preg_match('/^[A-Z0-9]{8}$/D', $hotel['hotelId'] ?? ''))
            ->keyBy('hotelId');

        $rooms = (int) $criteria['rooms'];
        $nights = (int) Carbon::parse($criteria['check_in'])->diffInDays(Carbon::parse($criteria['check_out']));
        $query = [
            'checkInDate' => $criteria['check_in'],
            'checkOutDate' => $criteria['check_out'],
            'adults' => intdiv((int) $criteria['adults'], $rooms),
            'roomQuantity' => $rooms,
            'currency' => 'USD',
            'bestRateOnly' => 'false',
        ];

        $offers = [];
        foreach ($this->client->hotelOffers($hotels->keys()->all(), $query) as $property) {
            $hotelId = data_get($property, 'hotel.hotelId');
            if (! $hotelId || ! $hotels->has($hotelId) || ! filter_var($property['available'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $hotel = array_replace_recursive($hotels->get($hotelId), $property['hotel']);
            foreach ($property['offers'] ?? [] as $rate) {
                $offer = $this->mapRate($hotel, $rate, $criteria['destination_label'], $rooms, $nights);
                if ($offer !== null) {
                    $offers[$hotelId][$offer['rate_key']] = $offer;
                }
            }
        }

        return collect($offers)->flatMap(fn (array $rates) => array_values($rates))->values()->all();
    }

    private function mapRate(array $hotel, array $rate, string $destination, int $rooms, int $nights): ?array
    {
        $id = $rate['id'] ?? '';
        $currency = strtoupper((string) data_get($rate, 'price.currency', ''));
        $total = data_get($rate, 'price.total');
        if ($id === '' || ! preg_match('/^[A-Z]{3}$/D', $currency) || ! is_numeric($total) || (float) $total < 0
            || (isset($rate['roomQuantity']) && (int) $rate['roomQuantity'] !== $rooms)) {
            return null;
        }

        // The supplier's offer price covers one room for the entire stay.
        $totalMinor = (int) round((float) $total * 100) * $rooms;
        $roomCategory = data_get($rate, 'room.typeEstimated.category');
        $roomName = $roomCategory ? Str::headline($roomCategory) : 'Available room';
        $firstDescriptionLine = preg_split('/\R/', trim((string) data_get($rate, 'room.description.text')))[0];
        $taxes = (array) data_get($rate, 'price.taxes', []);

        return [
            'hotel_code' => $hotel['hotelId'],
            'name' => Str::limit($hotel['name'] ?? $hotel['hotelId'], 255, ''),
            'rating' => is_numeric($hotel['rating'] ?? null) ? (float) $hotel['rating'] : null,
            'location' => [
                'address' => implode(', ', (array) data_get($hotel, 'address.lines', [])),
                'city' => data_get($hotel, 'address.cityName', $destination),
                'country_code' => data_get($hotel, 'address.countryCode'),
                'latitude' => data_get($hotel, 'geoCode.latitude', $hotel['latitude'] ?? null),
                'longitude' => data_get($hotel, 'geoCode.longitude', $hotel['longitude'] ?? null),
            ],
            'amenities' => array_map(Str::headline(...), (array) ($hotel['amenities'] ?? [])),
            'room_name' => $roomName,
            'rate_name' => $firstDescriptionLine !== '' ? Str::limit($firstDescriptionLine, 255, '') : 'Available rate',
            'rate_key' => $id,
            'refundable' => strtoupper((string) data_get($rate, 'policies.refundable.cancellationRefund')) === 'REFUNDABLE',
            'breakfast_included' => in_array($rate['boardType'] ?? '', ['BREAKFAST', 'BUFFET_BREAKFAST', 'CARIBBEAN_BREAKFAST', 'CONTINENTAL_BREAKFAST', 'ENGLISH_BREAKFAST', 'FULL_BREAKFAST', 'ALL_INCLUSIVE', 'FULL_BOARD', 'HALF_BOARD'], true),
            'currency' => $currency,
            'total_minor' => $totalMinor,
            'nightly_minor' => (int) round($totalMinor / $nights),
            'pricing' => [
                'tax_inclusive' => $taxes !== [] && collect($taxes)->every(fn (array $tax) => filter_var($tax['included'] ?? false, FILTER_VALIDATE_BOOLEAN)),
            ],
        ];
    }
}
