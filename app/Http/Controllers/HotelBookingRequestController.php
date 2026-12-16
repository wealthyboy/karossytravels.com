<?php

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use App\Models\HotelOffer;
use App\Support\CurrencyMetadata;
use App\Support\PhoneCountryCodes;
use App\Support\ServiceEnquirySubmission;
use App\Travel\Pricing\DisplayCurrencyResolver;
use App\Travel\Pricing\ExchangeRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class HotelBookingRequestController extends Controller
{
    public function __invoke(
        Request $request,
        HotelOffer $offer,
        ServiceEnquirySubmission $enquiries,
        DisplayCurrencyResolver $currency,
        ExchangeRateService $rates,
    ): JsonResponse|RedirectResponse {
        abort_unless($offer->requiresStaffConfirmation(), 404);
        $offer->loadMissing('search');
        $json = $request->routeIs('api.v1.hotels.request') || $request->expectsJson();
        if ($offer->expires_at->isPast()) {
            $message = 'This rate has expired. Please search again for the latest price.';

            return $json ? response()->json(['message' => $message, 'error_code' => 'HOTEL_RATE_EXPIRED'], 410)
                : redirect()->route('hotels.rooms', $offer)->with('warning', $message);
        }

        $input = $request->validate([
            'full_name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone_code' => ['nullable', 'string', 'regex:/^\+[0-9]{1,4}$/'],
            'phone' => ['required', 'string', 'max:40'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
        ]);
        $phone = PhoneCountryCodes::normalize($input['phone_code'] ?? null, $input['phone']);
        if ((! isset($input['phone_code']) && ! str_starts_with(trim($input['phone']), '+')) || ! preg_match('/^\+[0-9]{7,15}$/D', $phone)) {
            $message = 'Enter a valid phone number with its international country code.';

            return $json ? response()->json(['message' => $message, 'errors' => ['phone' => [$message]]], 422)
                : back()->withInput()->withErrors(['phone' => $message]);
        }

        $quote = $rates->convertMinor($offer->selling_total_minor, $offer->currency, $currency->resolve($request));
        $result = $enquiries->submit([
            'full_name' => $input['full_name'],
            'email' => $input['email'],
            'phone' => $phone,
            'hotel' => $offer->name,
            'destination' => $offer->search->destination_label,
            'room' => $offer->room_name,
            'rate' => $offer->rate_name,
            'check_in' => $offer->search->check_in->toDateString(),
            'check_out' => $offer->search->check_out->toDateString(),
            'rooms' => $offer->search->rooms,
            'adults' => $offer->search->adults,
            'quoted_total' => CurrencyMetadata::format($quote['amount_minor'], $quote['currency']).' '.$quote['currency'],
            'supplier' => 'Amadeus',
            'property_code' => $offer->hotel_code,
            'karossy_offer_id' => $offer->id,
            'special_requests' => $input['special_requests'] ?? null,
        ], 'hotel_booking');

        return $json ? ApiResponse::success($request, $result, status: 201)
            : redirect()->route('hotels.checkout', $offer)->with('hotel_booking_request', $result);
    }
}
