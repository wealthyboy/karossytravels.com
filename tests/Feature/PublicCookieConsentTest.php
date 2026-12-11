<?php

namespace Tests\Feature;

use App\Support\PublicCookieConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PublicCookieConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_optional_public_search_analytics_require_an_active_choice(): void
    {
        $criteria = [
            'origin' => 'LOS', 'destination' => 'LHR', 'departure_date' => now()->addWeek()->toDateString(),
            'trip_type' => 'one_way', 'cabin' => 'economy', 'adults' => 1, 'children' => 0, 'infants' => 0,
            'currency' => 'NGN', 'session_id' => (string) Str::uuid(),
        ];

        $this->postJson(route('flights.search.store'), $criteria)->assertOk();
        $this->assertDatabaseCount('analytics_events', 0);
        $this->withCredentials()->withUnencryptedCookie(PublicCookieConsent::NAME, 'v1.analytics')
            ->postJson(route('flights.search.store'), $criteria)->assertOk();
        $this->assertDatabaseHas('analytics_events', ['event' => 'flight_search_completed']);
        $this->withUnencryptedCookie(PublicCookieConsent::NAME, 'v1.necessary')
            ->postJson(route('flights.search.store'), $criteria)->assertOk();
        $this->assertDatabaseCount('analytics_events', 1);
        $this->assertDatabaseCount('flight_searches', 3);
    }
}
