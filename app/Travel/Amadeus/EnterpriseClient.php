<?php

namespace App\Travel\Amadeus;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class EnterpriseClient
{
    private ?string $token = null;
    private int $tokenExpiresAt = 0;

    public function __construct(private readonly array $config) {}

    public function search(array $query): array
    {
        return $this->request('/v2/shopping/flight-offers', $query, ['X-HTTP-Method-Override' => 'GET']);
    }

    public function price(array $offer): array
    {
        return $this->request('/v1/shopping/flight-offers/pricing', ['data' => ['type' => 'flight-offers-pricing', 'flightOffers' => [$offer]]]);
    }

    public function createOrder(array $payload): array
    {
        if (isset($payload['data']['ticketingAgreement'])) {
            throw new RuntimeException('Unpaid holds must remain local to Karossy.');
        }

        return $this->request('/v1/booking/flight-orders', $payload);
    }

    public function issueOrder(string $orderId): array
    {
        if ($orderId === '') {
            throw new RuntimeException('An Amadeus order ID is required for issuance.');
        }

        return $this->request('/v1/booking/flight-orders/'.rawurlencode($orderId).'/issuance', [
            'data' => ['formOfPayments' => [['other' => ['method' => 'CASH']]]],
        ]);
    }

    public function getOrder(string $orderId): array
    {
        return $this->request('/v1/booking/flight-orders/'.rawurlencode($orderId), [], method: 'GET');
    }

    public function authenticate(): void
    {
        $host = $this->host();
        if ($this->token !== null && time() < $this->tokenExpiresAt) {
            return;
        }
        if (empty($this->config['client_id']) || empty($this->config['client_secret'])) {
            throw new RuntimeException('Amadeus '.$this->environment().' credentials are missing.');
        }
        try {
            $response = Http::asForm()->acceptJson()->timeout(20)->withOptions(['allow_redirects' => false])->post($host.'/v1/security/oauth2/token', array_filter([
                'grant_type' => 'client_credentials',
                'client_id' => $this->config['client_id'],
                'client_secret' => $this->config['client_secret'],
                'guest_office_id' => $this->config['guest_office_id'] ?? null,
            ], fn ($value) => $value !== null));
        } catch (ConnectionException) {
            throw new RuntimeException('Amadeus authentication could not connect.');
        }
        $body = $this->decode($response, 'authentication');
        if (! is_string($body['access_token'] ?? null) || $body['access_token'] === '' || (int) ($body['expires_in'] ?? 0) <= 0) {
            throw new RuntimeException('Amadeus returned an invalid token response.');
        }
        $this->token = $body['access_token'];
        $this->tokenExpiresAt = time() + max(0, (int) $body['expires_in'] - 60);
    }

    private function request(string $path, array $payload, array $headers = [], string $method = 'POST'): array
    {
        $this->authenticate();
        try {
            // Reservation/issuance writes must never be automatically retried.
            $request = Http::withToken($this->token)->acceptJson()->asJson()
                ->timeout((int) ($this->config['timeout'] ?? 45))
                ->withOptions(['allow_redirects' => false])->withHeaders($headers);
            $url = $this->host().$path;
            $response = $method === 'GET' ? $request->get($url) : $request->post($url, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('Amadeus did not respond. Reconcile the order before retrying a booking or issuance.');
        }

        return $this->decode($response, 'request');
    }

    private function decode(Response $response, string $operation): array
    {
        if (! $response->successful() || ! is_array($response->json())) {
            // Never include provider bodies, credentials, tokens or traveler details.
            if ((int) $response->json('errors.0.code') === 9112) {
                throw new RuntimeException('Amadeus rejected ticketing authority for this office (9112).', 9112);
            }
            throw new RuntimeException('Amadeus '.$this->environment().' '.$operation.' failed (HTTP '.$response->status().').');
        }

        return $response->json();
    }

    protected function host(): string
    {
        $host = rtrim((string) ($this->config['base_url'] ?? ''), '/');
        if (! preg_match('~^https://(?:[a-z0-9-]+\.)+amadeus\.com$~D', $host)
            || str_starts_with($host, 'https://test.')) {
            throw new RuntimeException('Configure the production Amadeus Enterprise host supplied for this office.');
        }

        return $host;
    }

    protected function environment(): string
    {
        return 'production';
    }
}
