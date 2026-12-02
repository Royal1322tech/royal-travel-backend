<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class GooglePlacesService
{
    public function configured(): bool
    {
        return filled(config('services.google_places.api_key'));
    }

    public function suggest(string $query, string $language, string $sessionToken, array $city): array
    {
        $body = $this->request(
            'suggestions.placePrediction.placeId,suggestions.placePrediction.structuredFormat'
        )->post('places:autocomplete', [
            'input' => $query,
            'languageCode' => $language,
            'sessionToken' => $sessionToken,
            'locationRestriction' => ['circle' => [
                'center' => ['latitude' => $city['latitude'], 'longitude' => $city['longitude']],
                'radius' => $city['radius_km'] * 1000,
            ]],
        ])->throw()->json();

        if (!is_array($body) || !is_array($body['suggestions'] ?? [])) {
            throw new UnexpectedValueException('Invalid place suggestions response.');
        }

        $places = [];
        foreach ($body['suggestions'] ?? [] as $suggestion) {
            $prediction = $suggestion['placePrediction'] ?? [];
            $id = $prediction['placeId'] ?? null;
            $name = $prediction['structuredFormat']['mainText']['text'] ?? null;
            if (!is_string($id) || $id === '' || !is_string($name) || $name === '') {
                continue;
            }

            $places[] = [
                'place_id' => $id,
                'name' => $name,
                'address' => $prediction['structuredFormat']['secondaryText']['text'] ?? null,
            ];
        }

        return $places;
    }

    public function details(string $placeId, string $language, string $sessionToken): ?array
    {
        $response = $this->request('displayName,formattedAddress,location')
            ->get('places/' . rawurlencode($placeId), [
                'languageCode' => $language,
                'sessionToken' => $sessionToken,
            ]);

        if ($response->notFound()) {
            return null;
        }

        $body = $response->throw()->json();
        $name = $body['displayName']['text'] ?? null;
        $latitude = RateHawkPublicHotelProjector::coordinate($body['location']['latitude'] ?? null, 90.0);
        $longitude = RateHawkPublicHotelProjector::coordinate($body['location']['longitude'] ?? null, 180.0);
        if (!is_string($name) || $name === '' || $latitude === null || $longitude === null) {
            throw new UnexpectedValueException('Invalid place details response.');
        }

        return [
            'name' => $name,
            'address' => $body['formattedAddress'] ?? null,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];
    }

    private function request(string $fields): PendingRequest
    {
        return Http::baseUrl('https://places.googleapis.com/v1/')
            ->acceptJson()
            ->withoutRedirecting()
            ->connectTimeout(3)
            ->timeout(8)
            ->withHeaders([
                'X-Goog-Api-Key' => trim((string) config('services.google_places.api_key')),
                'X-Goog-FieldMask' => $fields,
            ]);
    }
}
