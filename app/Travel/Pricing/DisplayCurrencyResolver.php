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
        if ($selected !== 'AUTO' && in_array($accountCurrency, $supported, true)) {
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
        $address = $ip === null ? false : inet_pton($ip);
        if ($address !== false && strlen($address) === 16 && str_starts_with($address, str_repeat("\0", 10)."\xff\xff")) {
            $ip = inet_ntop(substr($address, 12));
        }

        if (in_array($ip, ['127.0.0.1', '::1'], true) && ! app()->isProduction()) {
            return config('travel.currency.local_country', 'NG');
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return null;
        }

        if ($this->isNigerianIp($ip)) {
            return 'NG';
        }
        if (! config('travel.currency.geo_lookup_enabled')) {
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

    private function isNigerianIp(string $ip): bool
    {
        $address = inet_pton($ip);
        $ranges = require resource_path('data/nigerian-ip-ranges.php');
        $low = 0;
        $high = count($ranges) - 1;

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            [$first, $last] = $ranges[$middle];
            $start = inet_pton($first);
            $version = strlen($address) <=> strlen($start);
            $comparison = $version ?: strcmp($address, $start);
            if ($comparison < 0) {
                $high = $middle - 1;
            } elseif ($version > 0 || strcmp($address, inet_pton($last)) > 0) {
                $low = $middle + 1;
            } else {
                return true;
            }
        }

        return false;
    }

    private function normalizeCountry(mixed $value): ?string
    {
        $country = is_string($value) ? strtoupper(trim($value)) : '';

        return preg_match('/^[A-Z]{2}$/D', $country) && ! in_array($country, ['XX', 'ZZ'], true) ? $country : null;
    }
}
