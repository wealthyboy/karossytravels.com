<?php

namespace App\Services\Zoho;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class ZohoClient
{
    public function configured(string $service): bool
    {
        return in_array($service, ['mail', 'campaigns'], true) && (bool) (config('zoho.client_id') && config('zoho.client_secret') && config("zoho.$service.refresh_token"));
    }

    public function request(string $service, string $method, string $path, array $data = []): array
    {
        if (! in_array($service, ['mail', 'campaigns'], true)) {
            throw new RuntimeException('Unsupported Zoho service.');
        }
        $region = config('zoho.region');
        if (! in_array($region, ['com', 'eu', 'in', 'com.au', 'jp', 'ca', 'com.cn', 'sa'], true)) {
            throw new RuntimeException('Configure the Zoho account region.');
        }
        $credentials = [config('zoho.client_id'), config('zoho.client_secret'), config("zoho.$service.refresh_token")];
        if (in_array(null, $credentials, true) || in_array('', $credentials, true)) {
            throw new RuntimeException('Zoho '.$service.' OAuth connection is not configured.');
        }
        $cacheKey = 'zoho-token:'.hash('sha256', implode('|', $credentials).$region);
        $token = Cache::get($cacheKey);
        if (! $token) {
            $response = Http::asForm()->timeout(20)->withOptions(['allow_redirects' => false])->post("https://accounts.zoho.$region/oauth/v2/token", ['grant_type' => 'refresh_token', 'client_id' => $credentials[0], 'client_secret' => $credentials[1], 'refresh_token' => $credentials[2]]);
            if (! $response->successful() || ! is_string($response->json('access_token'))) {
                throw new RuntimeException('Zoho OAuth authentication failed.');
            }
            $token = $response->json('access_token');
            Cache::put($cacheKey, $token, max(1, (int) $response->json('expires_in', 3600) - 60));
        }
        $request = Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$token])->acceptJson()->timeout(30)->withOptions(['allow_redirects' => false]);
        $url = "https://$service.zoho.$region".$path;
        $response = $method === 'GET' ? $request->get($url, $data) : $request->asForm()->post($url, $data);
        if ($response->status() === 401) {
            Cache::forget($cacheKey);
        }
        $result = $response->json();
        if (! $response->successful() || ! is_array($result) || ($service === 'mail' && (int) data_get($result, 'status.code', 200) >= 400) || ($service === 'campaigns' && (string) ($result['code'] ?? '') !== '200')) {
            // Keep provider bodies and credentials out of logs and HTTP responses.
            throw new RuntimeException('Zoho '.$service.' request failed (HTTP '.$response->status().').');
        }

        return $result;
    }
}
