<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\B2B\Hotels;

use App\Http\Controllers\Controller;
use App\Services\Hotels\GooglePlacesService;
use App\Services\Hotels\RateHawkDestinationService;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

final class PlaceSearchController extends Controller
{
    public function __construct(
        private readonly GooglePlacesService $places,
        private readonly RateHawkDestinationService $destinations,
    ) {}

    public function suggest(Request $request): JsonResponse
    {
        $data = $request->validate($this->commonRules() + [
            'q' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        return $this->forCity($data['destination'], function (array $city) use ($data): JsonResponse {
            $suggestions = $this->places->suggest($data['q'], $data['language'] ?? 'en', $data['session_token'], $city);

            return $this->success($suggestions);
        });
    }

    public function details(Request $request): JsonResponse
    {
        $data = $request->validate($this->commonRules() + [
            'place_id' => ['required', 'string', 'max:512', 'regex:/^[A-Za-z0-9_-]+$/D'],
        ]);

        return $this->forCity($data['destination'], function (array $city) use ($data): JsonResponse {
            $place = $this->places->details($data['place_id'], $data['language'] ?? 'en', $data['session_token']);
            if ($place === null) {
                return $this->failure('PLACE_NOT_FOUND', 'Place not found.', 404);
            }
            if ($this->distanceKm($city, $place) > $city['radius_km']) {
                return $this->failure('PLACE_OUTSIDE_DESTINATION', 'Place is outside the selected destination.', 422);
            }

            return $this->success($place);
        });
    }

    private function commonRules(): array
    {
        return [
            'destination' => ['required', 'string', 'max:40', 'regex:' . RateHawkDestinationService::TOKEN_PATTERN],
            'language' => ['sometimes', Rule::in(['en', 'ar'])],
            'session_token' => ['required', 'string', 'max:36', 'regex:/^[A-Za-z0-9_-]+$/D'],
        ];
    }

    private function forCity(string $destination, Closure $lookup): JsonResponse
    {
        $city = $this->destinations->city($destination);
        if ($city === null) {
            return $this->failure('DESTINATION_NOT_MAPPABLE', 'Place search is not available for this destination.', 422);
        }
        if (!$this->places->configured()) {
            return $this->failure('PLACES_NOT_CONFIGURED', 'Place search is not configured.', 503);
        }

        try {
            return $lookup($city);
        } catch (ConnectionException | RequestException | UnexpectedValueException) {
            return $this->failure('PLACES_UNAVAILABLE', 'Place search is temporarily unavailable.', 503);
        }
    }

    private function distanceKm(array $city, array $place): float
    {
        $cityLat = deg2rad($city['latitude']);
        $placeLat = deg2rad($place['latitude']);
        $longitudeDifference = deg2rad($place['longitude'] - $city['longitude']);
        $a = sin(($placeLat - $cityLat) / 2) ** 2
            + cos($cityLat) * cos($placeLat) * sin($longitudeDifference / 2) ** 2;

        return 2 * 6371.0088 * asin(sqrt(min(1.0, $a)));
    }

    private function success(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'code' => 'OK', 'data' => $data])
            ->header('Cache-Control', 'no-store');
    }

    private function failure(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'code' => $code, 'message' => $message], $status)
            ->header('Cache-Control', 'no-store');
    }
}
