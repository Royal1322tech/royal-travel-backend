<?php

namespace App\Services\Hotels;

/** Strict allowlist: never return raw supplier content or booking identifiers. */
final class RateHawkPublicHotelProjector
{
    public function preview(int $index, array $rooms, array $content): array
    {
        $image = $content['images'][0] ?? ($content['images_ext'][0]['url'] ?? null);
        if (is_string($image)) {
            $image = str_replace('{size}', '640x400', $image);
            // Only HTTPS image URLs may be returned.
            if (!str_starts_with($image, 'https://')) $image = null;
        } else {
            $image = null;
        }

        return [
            'result_index' => $index, // position only, NOT a hotel ID
            'name' => is_string($content['name'] ?? null) ? $content['name'] : null,
            'address' => is_string($content['address'] ?? null) ? $content['address'] : null,
            'stars' => is_numeric($content['star_rating'] ?? null)
                ? (float) $content['star_rating'] : null,
            'image' => $image,
            // From the content already loaded for this card; never fetched for this purpose.
            'latitude' => self::coordinate($content['latitude'] ?? null, 90.0),
            'longitude' => self::coordinate($content['longitude'] ?? null, 180.0),
            'rooms' => $rooms,
            'pricing_status' => 'unverified',
            'booking_enabled' => false,
        ];
    }

    /**
     * A finite coordinate within [-limit, limit], or null. Shared by the search
     * cards and the rooms response so both apply the same range check.
     */
    public static function coordinate(mixed $value, float $limit): ?float
    {
        if (is_string($value) && is_numeric(trim($value))) {
            $value = (float) trim($value);
        }
        if (!is_int($value) && !is_float($value)) {
            return null;
        }
        $value = (float) $value;

        return is_finite($value) && $value >= -$limit && $value <= $limit ? $value : null;
    }
}
