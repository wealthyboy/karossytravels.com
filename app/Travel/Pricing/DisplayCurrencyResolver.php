<?php

namespace App\Travel\Pricing;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

final class DisplayCurrencyResolver
{
    public function resolve(Request $request): string
    {
        $supported = array_map('strtoupper', config('travel.currency.supported', ['NGN', 'USD']));

        // Native clients send the currency selected in the app with each search.
        // Their request value must win because native searches are stateless.
        $requested = strtoupper((string) $request->input('currency', ''));
        $isNativeClient = $request->header('X-Client-Platform') === 'mobile';
        if ($isNativeClient && in_array($requested, $supported, true)) {
            return $requested;
        }

        // On the website, the session is the source of truth after a customer uses
        // the selector. Search/listing URLs can retain an older hidden currency
        // query parameter, so reading it first would undo the customer's choice.
        $selected = $request->hasSession() ? strtoupper((string) $request->session()->get('display_currency', '')) : '';
        if (in_array($selected, $supported, true)) {
            return $selected;
        }

        // Signed-in customers keep their saved preference across devices.
        $accountCurrency = strtoupper((string) $request->user()?->currency_code);
        if (in_array($accountCurrency, $supported, true)) {
            return $accountCurrency;
        }

        // Business rule: Nigerian traffic starts in Naira; every other country
        // and an unavailable lookup safely starts in US Dollars.
        $country = $this->countryCode($request);

        return $country === 'NG' ? 'NGN' : 'USD';
    }

    private function countryCode(Request $request): ?string
    {
        foreach (['CF-IPCountry', 'X-AppEngine-Country'] as $header) {
            if ($country = $this->normalizeCountry($request->header($header))) {
                return $country;
            }
        }
        $country = $this->countryFromIp($request->ip());
        if ($country !== null) {
            return $country;
        }

        if ($request->header('X-Client-Platform') === 'mobile') {
            return $this->normalizeCountry($request->header('X-Country-Code'));
        }

        return null;
    }

    private function countryFromIp(?string $ip): ?string
    {
        if (in_array($ip, ['127.0.0.1', '::1'], true) && ! app()->isProduction()) {
            return config('travel.currency.local_country', 'NG');
        }
        if (! config('travel.currency.geo_lookup_enabled') || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return null;
        }

        // Cache only the country code and hash the cache key so a readable visitor
        // IP address is not retained by this feature.
        return $this->normalizeCountry(Cache::remember('travel:country:'.sha1($ip), now()->addDay(), function () use ($ip): ?string {
            try {
                $url = str_replace('{ip}', rawurlencode($ip), (string) config('travel.currency.geo_url'));
                $response = Http::acceptJson()->timeout(3)->get($url);

                return $response->successful() ? $this->normalizeCountry($response->json('country_code')) : null;
            } catch (Throwable) {
                return null;
            }
        }));
    }

    private function normalizeCountry(mixed $value): ?string
    {
        $country = is_string($value) ? strtoupper(trim($value)) : '';

        return preg_match('/^[A-Z]{2}$/D', $country) && ! in_array($country, ['XX', 'ZZ'], true) ? $country : null;
    }
}
