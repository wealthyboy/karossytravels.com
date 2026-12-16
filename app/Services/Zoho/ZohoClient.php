<?php

namespace App\Services\Zoho;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class ZohoClient
{
    public function oauthConfigured(): bool
    {
        return (bool) (config('zoho.client_id') && config('zoho.client_secret'));
    }

    public function configured(string $service): bool
    {
        return in_array($service, ['mail', 'campaigns'], true) && $this->oauthConfigured() && (bool) config("zoho.$service.refresh_token");
    }

    public function authorizationUrl(string $redirectUri, string $state, string $email, string $challenge): string
    {
        return $this->accountsUrl().'/oauth/v2/auth?'.http_build_query([
            'client_id' => config('zoho.client_id'),
            'redirect_uri' => $redirectUri,
            'scope' => 'ZohoMail.accounts.READ,ZohoMail.folders.READ,ZohoMail.messages.READ,ZohoMail.messages.CREATE',
            'response_type' => 'code',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
            'login_hint' => $email,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, string $redirectUri, string $verifier): string
    {
        $result = $this->oauthToken([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ]);
        $refreshToken = $result['refresh_token'] ?? null;
        if (! is_string($refreshToken) || $refreshToken === '') {
            throw new RuntimeException('Zoho did not grant ongoing mailbox access. Try connecting again.');
        }

        $this->cacheToken($this->tokenCacheKey($refreshToken), $result);

        return $refreshToken;
    }

    public function request(string $service, string $method, string $path, array $data = [], ?string $refreshToken = null): array
    {
        if (! in_array($service, ['mail', 'campaigns'], true)) {
            throw new RuntimeException('Unsupported Zoho service.');
        }
        $region = $this->region();
        $refreshToken ??= config("zoho.$service.refresh_token");
        if (! $this->oauthConfigured() || ! $refreshToken) {
            throw new RuntimeException('Zoho '.$service.' OAuth connection is not configured.');
        }
        $cacheKey = $this->tokenCacheKey($refreshToken);
        $token = Cache::get($cacheKey);
        if (! $token) {
            $result = $this->oauthToken(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
            $token = $this->cacheToken($cacheKey, $result);
        }
        $request = $this->http()->withHeaders(['Authorization' => 'Zoho-oauthtoken '.$token]);
        $host = $service === 'mail' && $region === 'ca' ? 'mail.zohocloud.ca' : "$service.zoho.$region";
        $url = 'https://'.$host.$path;
        try {
            $response = $method === 'GET' ? $request->get($url, $data)
                : ($service === 'mail' ? $request->asJson() : $request->asForm())->post($url, $data);
        } catch (ConnectionException) {
            throw new ZohoRequestException('Zoho '.$service.' could not confirm the request.', deliveryUnknown: true);
        }
        if ($response->status() === 401) {
            Cache::forget($cacheKey);
        }
        $result = $response->json();
        $requestStatus = $response->status();
        $providerStatus = is_array($result) ? (int) data_get($result, 'status.code', 200) : 0;
        if (! $response->successful() || ! is_array($result) || ($service === 'mail' && $providerStatus >= 400) || ($service === 'campaigns' && (string) ($result['code'] ?? '') !== '200')) {
            // Keep provider bodies and credentials out of logs and HTTP responses.
            $status = $providerStatus >= 400 ? $providerStatus : $requestStatus;
            throw new ZohoRequestException('Zoho '.$service.' request failed ('.$status.').',
                deliveryUnknown: $status === 408 || $status >= 500 || ($status < 400 && ! is_array($result)));
        }

        return $result;
    }

    private function oauthToken(array $data): array
    {
        if (! $this->oauthConfigured()) {
            throw new RuntimeException('The server needs a Zoho OAuth client ID and secret.');
        }
        try {
            $response = $this->http()->asForm()->post($this->accountsUrl().'/oauth/v2/token', [
                'client_id' => config('zoho.client_id'),
                'client_secret' => config('zoho.client_secret'),
                ...$data,
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Could not reach Zoho Accounts.');
        }
        $result = $response->json();
        if (! $response->successful() || ! is_string($result['access_token'] ?? null) || $result['access_token'] === '') {
            throw new RuntimeException('Zoho OAuth authentication failed. Check the client settings or reconnect the mailbox.');
        }

        return $result;
    }

    private function cacheToken(string $key, array $result): string
    {
        $token = $result['access_token'];
        Cache::put($key, $token, max(1, (int) ($result['expires_in'] ?? 3600) - 60));

        return $token;
    }

    private function tokenCacheKey(string $refreshToken): string
    {
        return 'zoho-token:'.hash('sha256', implode('|', [
            config('zoho.client_id'), config('zoho.client_secret'), $refreshToken, $this->region(),
        ]));
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(8)->timeout(25)->withOptions(['allow_redirects' => false]);
    }

    private function accountsUrl(): string
    {
        $region = $this->region();

        return match ($region) {
            'ca' => 'https://accounts.zohocloud.ca',
            'com.cn' => 'https://accounts.zoho.cn',
            default => 'https://accounts.zoho.'.$region,
        };
    }

    private function region(): string
    {
        $region = config('zoho.region');
        if (! in_array($region, ['com', 'eu', 'in', 'com.au', 'jp', 'ca', 'com.cn', 'ae', 'sa'], true)) {
            throw new RuntimeException('Configure the Zoho account region.');
        }

        return $region;
    }
}
