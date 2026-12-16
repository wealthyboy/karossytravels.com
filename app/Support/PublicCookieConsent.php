<?php

namespace App\Support;

use Illuminate\Http\Request;

final class PublicCookieConsent
{
    public const NAME = 'karossy_cookie_consent';

    public static function allowsAnalytics(Request $request): bool
    {
        return $request->cookie(self::NAME) === 'v1.analytics';
    }
}
