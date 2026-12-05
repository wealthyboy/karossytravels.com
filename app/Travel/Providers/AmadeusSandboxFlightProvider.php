<?php

namespace App\Travel\Providers;

use App\Travel\Amadeus\OfferMapper;
use App\Travel\Amadeus\SandboxClient;
use App\Travel\Amadeus\SearchRequestBuilder;
use App\Travel\Contracts\FlightProvider;

final class AmadeusSandboxFlightProvider implements FlightProvider
{
    public function __construct(private readonly SandboxClient $client, private readonly SearchRequestBuilder $builder, private readonly OfferMapper $mapper) {}

    public function name(): string
    {
        return 'amadeus_sandbox';
    }

    public function search(array $criteria): array
    {
        $response = $this->client->search($this->builder->build($criteria));

        return array_map(fn (array $offer) => $this->mapper->map($offer), $response['data'] ?? []);
    }
}
