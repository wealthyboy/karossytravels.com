<?php

namespace App\Travel\Providers;

use App\Travel\Amadeus\EnterpriseClient;
use App\Travel\Amadeus\OfferMapper;
use App\Travel\Amadeus\SearchRequestBuilder;
use App\Travel\Contracts\FlightProvider;

final class AmadeusFlightProvider implements FlightProvider
{
    public function __construct(
        private readonly EnterpriseClient $client,
        private readonly SearchRequestBuilder $builder,
        private readonly OfferMapper $mapper,
        private readonly string $provider = 'amadeus',
    ) {}

    public function name(): string
    {
        return $this->provider;
    }

    public function search(array $criteria): array
    {
        $response = $this->client->search($this->builder->build($criteria));
        $carrierNames = (array) data_get($response, 'dictionaries.carriers', []);

        return array_map(function (array $offer) use ($carrierNames): array {
            $mapped = $this->mapper->map($offer);
            $codes = [
                $mapped['validating_airline'],
                ...array_column($mapped['segments'], 'marketing_airline'),
                ...array_column($mapped['segments'], 'operating_airline'),
            ];

            return [...$mapped, 'carrier_names' => array_intersect_key($carrierNames, array_fill_keys($codes, true))];
        }, $response['data'] ?? []);
    }
}
