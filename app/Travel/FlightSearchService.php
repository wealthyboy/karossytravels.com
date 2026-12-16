<?php

namespace App\Travel;

use App\Models\Airline;
use App\Models\AnalyticsEvent;
use App\Models\FlightSearch;
use App\Travel\Contracts\FlightProvider;
use App\Travel\Data\FlightOffer;
use App\Travel\Pricing\OfferPricingService;
use App\Support\TravelLogger;
use Illuminate\Support\Facades\DB;
use Throwable;

final class FlightSearchService
{
    public function __construct(
        private readonly FlightProvider $provider,
        private readonly OfferPricingService $pricing,
        private readonly TravelLogger $travelLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<string, mixed>
     */
    public function search(array $criteria, bool $recordAnalytics = true): array
    {
        if (($criteria['trip_type'] ?? null) === 'multi_city') {
            $segments = array_values($criteria['segments'] ?? []);
            $firstSegment = $segments[0] ?? [];
            $lastSegment = $segments[count($segments) - 1] ?? [];

            // The database and analytics use these columns as a searchable
            // summary, while the complete itinerary remains in `segments`.
            $criteria['origin'] = $firstSegment['origin'] ?? '';
            $criteria['destination'] = $lastSegment['destination'] ?? '';
            $criteria['departure_date'] = $firstSegment['departure_date'] ?? null;
            $criteria['return_date'] = null;
        }

        $startedAt = hrtime(true);
        try {
            $providerOffers = $this->provider->search($criteria);
        } catch (Throwable $exception) {
            $durationMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);
            $errorMessage = trim($exception->getMessage());
            if ($errorMessage === '') {
                $previousMessage = trim((string) $exception->getPrevious()?->getMessage());
                $errorMessage = $previousMessage !== ''
                    ? $exception::class.' — '.$previousMessage
                    : $exception::class.' was thrown without an error message.';
            }

            $this->travelLogger->record('flight', 'search', $this->provider->name(), $criteria, [], [
                'status' => 'failed', 'session_id' => $criteria['session_id'] ?? null,
                'duration_ms' => $durationMs, 'error_message' => $errorMessage,
            ]);
            throw $exception;
        }
        $durationMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);
        $channel = auth()->user()?->isB2b() ? 'b2b' : (auth()->user()?->isAdmin() ? 'admin' : 'consumer');

        [$search, $offers] = DB::transaction(function () use ($criteria, $providerOffers, $durationMs, $channel): array {
            $search = FlightSearch::create([
                ...$criteria,
                'user_id' => auth()->id(),
                'channel' => $channel,
                'provider' => $this->provider->name(),
                'result_count' => count($providerOffers),
                'duration_ms' => $durationMs,
            ]);

            $offers = collect($providerOffers)->map(function (array $rawOffer) use ($search, $channel, $criteria): array {
                $offer = FlightOffer::fromProvider($rawOffer);
                $price = $this->pricing->price($offer, $channel, $criteria['currency'], 'airline', $criteria['departure_date'] ?? null, $criteria['origin'] ?? null, $criteria['destination'] ?? null);
                $expiresAt = now()->addMinutes((int) config('travel.offers.ttl_minutes', 15));

                $stored = $search->offers()->create([
                    'provider' => $this->provider->name(),
                    'provider_reference' => $offer->providerReference,
                    'provider_payload' => $rawOffer['provider_payload'] ?? null,
                    'channel' => $channel,
                    'currency' => $offer->currency,
                    'provider_total_minor' => $price['provider_total_minor'],
                    'markup_minor' => $price['markup_minor'],
                    'markdown_minor' => $price['markdown_minor'],
                    'selling_total_minor' => $price['selling_total_minor'],
                    'flight_deal_id' => $price['deal_id'],
                    'deal_discount_minor' => $price['deal_discount_minor'],
                    'itinerary' => $offer->segments,
                    'fare_summary' => [
                        'base_minor' => $offer->baseMinor,
                        'taxes_minor' => $offer->taxesMinor,
                        'validating_airline' => $offer->validatingAirline,
                        'refundable' => $offer->refundable,
                        'deal_id' => $price['deal_id'],
                        'deal_discount_minor' => $price['deal_discount_minor'],
                        'adjustment_type' => $price['adjustment_type'],
                        'adjustment_percent' => $price['adjustment_percent'],
                    ],
                    'expires_at' => $expiresAt,
                ]);

                return [
                    'id' => $stored->id,
                    'validating_airline' => $offer->validatingAirline,
                    'segments' => $offer->segments,
                    'price' => [
                        'currency' => $price['display_currency'],
                        'base_minor' => $price['display_base_minor'],
                        'taxes_minor' => $price['display_taxes_minor'],
                        'markup_minor' => $price['display_markup_minor'],
                        'markdown_minor' => $price['display_markdown_minor'],
                        'discount_minor' => $price['display_discount_minor'],
                        'total_minor' => $price['display_total_minor'],
                        'original_total_minor' => $price['display_total_minor'] + $price['display_discount_minor'],
                        'promotion_discount_minor' => $price['display_promotion_discount_minor'],
                        'provider_currency' => $offer->currency,
                        'exchange_rate' => $price['exchange_rate'],
                    ],
                    'refundable' => $offer->refundable,
                    'promotion' => $price['promotion'],
                    'expires_at' => $expiresAt->toIso8601String(),
                ];
            })->all();

            return [$search, $offers];
        });

        if ($recordAnalytics) {
            AnalyticsEvent::create([
                'event' => 'flight_search_completed',
                'service' => 'flights',
                'funnel_step' => 'search_results',
                'session_id' => $criteria['session_id'],
                'source' => $this->provider->name(),
                'properties' => [
                    'origin' => $criteria['origin'],
                    'destination' => $criteria['destination'],
                    'trip_type' => $criteria['trip_type'],
                    'cabin' => $criteria['cabin'],
                    'search_id' => $search->id,
                    'result_count' => count($offers),
                    'duration_ms' => $durationMs,
                ],
                'occurred_at' => now(),
            ]);
        }

        $this->travelLogger->record('flight', 'search', $this->provider->name(), $criteria, [
            'search_id' => $search->id,
            'offer_count' => count($offers),
            'currency' => data_get($offers, '0.price.currency', $criteria['currency']),
        ], ['session_id' => $criteria['session_id'], 'duration_ms' => $durationMs]);

        return [
            'provider' => $this->provider->name(),
            'search_id' => $search->id,
            'currency' => data_get($offers, '0.price.currency', $criteria['currency']),
            'offers' => $offers,
            'airline_names' => $this->airlineNames($offers, $providerOffers),
        ];
    }

    private function airlineNames(array $offers, array $providerOffers): array
    {
        $codes = collect($offers)->flatMap(fn (array $offer): array => [
            $offer['validating_airline'],
            ...array_column($offer['segments'], 'marketing_airline'),
            ...array_column($offer['segments'], 'operating_airline'),
        ])->filter()->unique()->values();

        if ($codes->isEmpty()) {
            return [];
        }

        $names = Airline::query()->whereIn('code', $codes)->pluck('name', 'code')->all();
        foreach ($providerOffers as $offer) {
            foreach ($offer['carrier_names'] ?? [] as $code => $name) {
                if (is_string($name) && trim($name) !== '' && strcasecmp(trim($name), (string) $code) !== 0) {
                    $names[$code] ??= trim($name);
                }
            }
        }

        return $names;
    }
}
