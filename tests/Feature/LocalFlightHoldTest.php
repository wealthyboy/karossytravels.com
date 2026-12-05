<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\FlightSearch;
use App\Models\TravelOffer;
use App\Models\User;
use App\Models\Role;
use App\Travel\LocalFlightHoldService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class LocalFlightHoldTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_hold_has_a_crm_reference_and_handler_but_no_supplier_reservation(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        Http::preventStrayRequests();
        Mail::fake();
        $agent = User::factory()->create(['status' => 'active']);
        $role = Role::firstOrCreate(['name' => 'customer-agent'], ['label' => 'Customer agent']);
        $agent->roles()->attach($role);
        $search = FlightSearch::create([
            'session_id' => 'local-hold-test', 'channel' => 'consumer', 'provider' => 'amadeus',
            'origin' => 'LOS', 'destination' => 'LHR', 'departure_date' => now()->addMonth()->toDateString(),
            'trip_type' => 'one_way', 'cabin' => 'economy', 'adults' => 1, 'currency' => 'NGN',
        ]);
        $offer = $search->offers()->create([
            'provider' => 'amadeus', 'provider_reference' => '1', 'currency' => 'NGN',
            'provider_total_minor' => 100000, 'markup_minor' => 10000, 'markdown_minor' => 0,
            'selling_total_minor' => 110000, 'itinerary' => [['origin' => 'LOS', 'destination' => 'LHR']],
            'expires_at' => now()->addMinutes(10),
        ]);
        $order = app(LocalFlightHoldService::class)->create($offer, new Customer,
            [['first_name' => 'Test', 'last_name' => 'Traveler']], ['email' => 'test@example.com']);
        $booking = $order->bookings->sole();
        self::assertStringStartsWith('KAR-', $order->reference);
        self::assertSame('pending_payment', $order->status);
        self::assertSame('pending', $booking->status);
        self::assertNull($booking->provider_locator);
        self::assertNull($booking->booked_at);
        self::assertFalse($booking->details['seat_reserved']);
        self::assertSame($agent->id, $booking->assigned_user_id);
        self::assertSame($agent->id, $booking->activities()->sole()->assigned_user_id);
        self::assertSame(110000, $order->total_minor);
        self::assertNull($order->payment_due_at);
        self::assertSame(0, $booking->tickets()->count());
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }
}
