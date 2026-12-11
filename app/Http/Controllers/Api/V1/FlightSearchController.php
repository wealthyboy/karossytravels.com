<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\FlightSearchRequest;
use App\Http\Responses\ApiResponse;
use App\Travel\FlightSearchService;
use Illuminate\Http\JsonResponse;
use Throwable;

final class FlightSearchController extends Controller
{
    public function __invoke(FlightSearchRequest $request, FlightSearchService $service): JsonResponse
    {
        try {
            $result = $service->search($request->validated());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'The airline service is temporarily unavailable. Please try again shortly.',
                'meta' => [
                    'api_version' => 'v1',
                    'request_id' => $request->attributes->get('request_id'),
                ],
            ], 503);
        }

        return ApiResponse::success(
            $request,
            ['offers' => $result['offers'], 'airline_names' => $result['airline_names']],
            [
                'currency' => $result['currency'],
                'search_id' => $result['search_id'],
                'offer_count' => count($result['offers']),
            ],
        );
    }
}
