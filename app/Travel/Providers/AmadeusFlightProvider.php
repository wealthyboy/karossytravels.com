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

        return array_map(fn (array $offer) => $this->mapper->map($offer), $response['data'] ?? []);
    }
}
