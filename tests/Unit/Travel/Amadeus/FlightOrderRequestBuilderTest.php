<?php

namespace Tests\Unit\Travel\Amadeus;

use App\Travel\Amadeus\FlightOrderRequestBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class FlightOrderRequestBuilderTest extends TestCase
{
    private function offer(): array
    {
        return ['type' => 'flight-offer', 'id' => '1', 'itineraries' => [['segments' => [['id' => '1']]]],
            'price' => ['currency' => 'NGN', 'total' => '150000.00'],
            'travelerPricings' => [['travelerId' => '1']]];
    }

    public function test_unpaid_holds_cannot_create_supplier_reservations(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new FlightOrderRequestBuilder)->build($this->offer(), [['id' => '1']], [['purpose' => 'STANDARD']], 1);
    }

    public function test_immediate_ticketing_offer_cannot_be_held(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new FlightOrderRequestBuilder)->build([...$this->offer(), 'instantTicketingRequired' => true], [['id' => '1']], [['purpose' => 'STANDARD']], 1);
    }

    public function test_different_passengers_cannot_be_booked_against_a_validated_fare(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new FlightOrderRequestBuilder)->build($this->offer(), [['id' => '2']], [['purpose' => 'STANDARD']]);
    }

    public function test_creating_an_order_does_not_claim_to_issue_a_ticket(): void
    {
        $payload = (new FlightOrderRequestBuilder)->build($this->offer(), [['id' => '1']], [['purpose' => 'STANDARD']]);
        self::assertSame($this->offer(), $payload['data']['flightOffers'][0]);
        self::assertArrayNotHasKey('tickets', $payload['data']);
        self::assertArrayNotHasKey('ticketingAgreement', $payload['data']);
    }
}
