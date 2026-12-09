<?php

namespace App\Services\Bookings;

use App\Services\Hotels\RateHawkRateNormalizer;

/**
 * Customer-safe room type and board taken from the verified prebook rate.
 * Shared by the B2B and Admin draft services so both store identical values.
 */
final class HotelRoomBoard
{
    /** Royal labels for RateHawk meal codes. Unknown codes fall back to the supplier meal name, then the code. */
    private const LABELS = [
        'nomeal' => 'Room only',
        'breakfast' => 'Breakfast',
        'breakfast-buffet' => 'Buffet breakfast',
        'continental-breakfast' => 'Continental breakfast',
        'american-breakfast' => 'American breakfast',
        'english-breakfast' => 'English breakfast',
        'half-board' => 'Half board',
        'half-board-breakfast' => 'Half board (breakfast and dinner)',
        'half-board-dinner' => 'Half board (breakfast and dinner)',
        'half-board-lunch' => 'Half board (breakfast and lunch)',
        'full-board' => 'Full board',
        'all-inclusive' => 'All inclusive',
        'super-all-inclusive' => 'Super all inclusive',
        'ultra-all-inclusive' => 'Ultra all inclusive',
        'dinner' => 'Dinner',
        'lunch' => 'Lunch',
        'breakfast-for-1' => 'Breakfast for 1 guest',
        'breakfast-for-2' => 'Breakfast for 2 guests',
    ];

    /** Columns for rt_hotel_booking_details, derived from the already-verified rate. */
    public static function fromRate(array $rate): array
    {
        $normalized = app(RateHawkRateNormalizer::class)->normalize($rate);
        $breakfast = $normalized['meal']['has_breakfast'] ?? null;
        $code = self::text($normalized['meal']['code'] ?? null, 64);

        return [
            'room_name' => self::text($normalized['room']['name'] ?? null, 255),
            'meal_code' => $code !== null && preg_match('/^[a-z0-9_-]+$/iD', $code) ? strtolower($code) : null,
            'meal_name' => self::text($normalized['meal']['name'] ?? null, 255),
            'has_breakfast' => is_bool($breakfast) ? $breakfast : null,
        ];
    }

    /** Readable board label, or null when nothing was recorded. */
    public static function boardLabel(?string $code, ?string $name): ?string
    {
        if ($code !== null && isset(self::LABELS[$code])) {
            return self::LABELS[$code];
        }

        return self::text($name, 255) ?? self::text($code, 64);
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
