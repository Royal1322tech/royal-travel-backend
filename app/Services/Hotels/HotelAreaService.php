<?php

declare(strict_types=1);

namespace App\Services\Hotels;

/**
 * Curated areas for "Search on map" (config/hotel_areas.php). In the RateHawk sandbox
 * only areas flagged sandbox_available are offered. Entries with an invalid centre or a
 * radius outside [MIN_RADIUS_KM, MAX_RADIUS_KM] are ignored.
 */
final class HotelAreaService
{
    public const MIN_RADIUS_KM = 0.5;
    public const MAX_RADIUS_KM = 10.0;
    public const SLUG_PATTERN = '/^[a-z][a-z0-9-]{1,59}$/D';

    public static function sandboxOnly(): bool
    {
        return config('services.ratehawk.environment', 'sandbox') === 'sandbox';
    }

    /** @return list<array> areas, optionally for one city */
    public function all(?string $city = null): array
    {
        $areas = [];
        foreach ((array) config('hotel_areas.cities', []) as $citySlug => $cityConfig) {
            if ($city !== null && $citySlug !== $city) {
                continue;
            }
            foreach ((array) ($cityConfig['areas'] ?? []) as $slug => $area) {
                $normalized = $this->normalize((string) $citySlug, (array) $cityConfig, (string) $slug, (array) $area);
                if ($normalized !== null && (!self::sandboxOnly() || $normalized['sandbox_available'])) {
                    $areas[] = $normalized;
                }
            }
        }

        return $areas;
    }

    public function find(string $slug): ?array
    {
        foreach ($this->all() as $area) {
            if ($area['slug'] === $slug) {
                return $area;
            }
        }

        return null;
    }

    private function normalize(string $city, array $cityConfig, string $slug, array $area): ?array
    {
        $latitude = RateHawkPublicHotelProjector::coordinate($area['latitude'] ?? null, 90.0);
        $longitude = RateHawkPublicHotelProjector::coordinate($area['longitude'] ?? null, 180.0);
        $radius = is_numeric($area['radius_km'] ?? null) ? (float) $area['radius_km'] : null;
        if (!preg_match(self::SLUG_PATTERN, $slug) || !preg_match(self::SLUG_PATTERN, $city)
            || $latitude === null || $longitude === null
            || $radius === null || $radius < self::MIN_RADIUS_KM || $radius > self::MAX_RADIUS_KM
            || !is_string($area['name_en'] ?? null)) {
            return null;
        }

        return [
            'city' => $city,
            'city_name_en' => (string) ($cityConfig['name_en'] ?? $city),
            'city_name_ar' => (string) ($cityConfig['name_ar'] ?? $cityConfig['name_en'] ?? $city),
            'slug' => $slug,
            'name_en' => $area['name_en'],
            'name_ar' => is_string($area['name_ar'] ?? null) ? $area['name_ar'] : $area['name_en'],
            'latitude' => $latitude,
            'longitude' => $longitude,
            'radius_km' => $radius,
            'sandbox_available' => ($area['sandbox_available'] ?? false) === true,
            'is_default' => ($cityConfig['default_area'] ?? null) === $slug,
        ];
    }
}
