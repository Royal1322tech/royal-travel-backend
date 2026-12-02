<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class PhotonPlacesService
{
    // The POI search covers more of the city than the default hotel map.
    private const CITY_RADIUS_KM = 15.0;
    private const EARTH_RADIUS_KM = 6371.0088;

    public function configured(): bool
    {
        return filled(config('services.photon.base_url'));
    }

    public function suggest(string $query, string $language, string $sessionToken, array $city, string $userId): array
    {
        $baseUrl = rtrim(trim((string) config('services.photon.base_url')), '/');
        if (strtolower((string) parse_url($baseUrl, PHP_URL_HOST)) === 'photon.komoot.io'
            && !Cache::add('photon:public-request-cooldown', true, 2)) {
            throw new UnexpectedValueException('Public Photon request limit reached.');
        }

        $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)
            ->get($baseUrl . '/api/', [
                'q' => $query,
                'lang' => $language,
                'bbox' => $this->boundingBox($city),
                'limit' => 5,
            ])->throw();
        $features = $response->json('features');
        if (!$response->successful() || !is_array($features)) {
            throw new UnexpectedValueException('Invalid Photon response.');
        }

        $suggestions = [];
        foreach ($features as $feature) {
            $properties = $feature['properties'] ?? [];
            $coordinates = $feature['geometry']['coordinates'] ?? [];
            $type = $properties['osm_type'] ?? '';
            $id = $properties['osm_id'] ?? '';
            $name = $properties['name'] ?? null;
            $latitude = RateHawkPublicHotelProjector::coordinate($coordinates[1] ?? null, 90.0);
            $longitude = RateHawkPublicHotelProjector::coordinate($coordinates[0] ?? null, 180.0);

            if (!in_array($type, ['N', 'W', 'R'], true) || !ctype_digit((string) $id)
                || !is_string($name) || trim($name) === '' || $latitude === null || $longitude === null
                || !$this->insideCity($city, $latitude, $longitude)) {
                continue;
            }

            $placeId = 'osm-' . $type . $id;
            $address = implode(', ', array_unique(array_filter([
                $properties['street'] ?? null,
                $properties['district'] ?? null,
                $properties['city'] ?? $properties['state'] ?? $city['name_en'],
                $properties['country'] ?? null,
            ], fn ($part) => is_string($part) && trim($part) !== '')));
            $summary = ['name' => $name, 'address' => $address ?: null];
            Cache::put(
                $this->cacheKey($city, $sessionToken, $userId, $placeId),
                $summary + ['latitude' => $latitude, 'longitude' => $longitude],
                now()->addMinutes(10)
            );
            $suggestions[$placeId] = ['place_id' => $placeId] + $summary;
        }

        return array_values($suggestions);
    }

    public function details(string $placeId, string $sessionToken, array $city, string $userId): ?array
    {
        return Cache::get($this->cacheKey($city, $sessionToken, $userId, $placeId));
    }

    public function insideCity(array $city, float $latitude, float $longitude): bool
    {
        $cityLat = deg2rad($city['latitude']);
        $placeLat = deg2rad($latitude);
        $deltaLng = deg2rad($longitude - $city['longitude']);
        $a = sin(($placeLat - $cityLat) / 2) ** 2 + cos($cityLat) * cos($placeLat) * sin($deltaLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(sqrt(min(1.0, $a))) <= self::CITY_RADIUS_KM;
    }

    private function boundingBox(array $city): string
    {
        $angle = self::CITY_RADIUS_KM / self::EARTH_RADIUS_KM;
        $latDelta = rad2deg($angle);
        $lngDelta = rad2deg(asin(sin($angle) / cos(deg2rad($city['latitude']))));

        return implode(',', [
            $city['longitude'] - $lngDelta,
            $city['latitude'] - $latDelta,
            $city['longitude'] + $lngDelta,
            $city['latitude'] + $latDelta,
        ]);
    }

    private function cacheKey(array $city, string $sessionToken, string $userId, string $placeId): string
    {
        return 'photon:place:' . hash('sha256', implode(':', [$city['slug'], $sessionToken, $userId, $placeId]));
    }
}
