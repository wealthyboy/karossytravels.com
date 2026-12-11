<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

final class InternationalPhone
{
    /** @return array<string, array{name: string, code: int}> */
    public static function countries(): array
    {
        static $countries;

        if ($countries === null) {
            $phone = PhoneNumberUtil::getInstance();
            $names = CountryOptions::all() + ['AC' => 'Ascension Island', 'TA' => 'Tristan da Cunha'];
            asort($names, SORT_NATURAL | SORT_FLAG_CASE);
            $countries = [];

            foreach ($names as $region => $name) {
                $code = $phone->getCountryCodeForRegion($region);
                if ($code > 0) {
                    $countries[$region] = ['name' => $name, 'code' => $code];
                }
            }
        }

        return $countries;
    }

    public static function normalize(string $number, ?string $country): ?string
    {
        $phone = PhoneNumberUtil::getInstance();
        if (str_starts_with($number, '00')) {
            $number = '+'.substr($number, 2);
        }

        try {
            $parsed = $phone->parse($number, $country);

            return $phone->isValidNumber($parsed) ? $phone->format($parsed, PhoneNumberFormat::E164) : null;
        } catch (NumberParseException) {
            return null;
        }
    }
}
