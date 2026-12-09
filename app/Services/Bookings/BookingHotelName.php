<?php

namespace App\Services\Bookings;

use App\Services\Hotels\RateHawkHotelContentService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Hotel name for booking documents, from data Royal already holds. Never calls RateHawk:
 * the local catalogue mapping first, then the cached hotel content (English, then Arabic).
 */
final class BookingHotelName
{
    /** Name to store at draft time; null when neither the catalogue nor the content cache has it. */
    public static function capture(int|string|null $hid, ?string $supplierId): ?string
    {
        $hid = trim((string) $hid);
        if ($hid === '' || !ctype_digit($hid)) {
            return null;
        }
        try {
            $name = $supplierId === null ? null : DB::table('rt_supplier_hotels as sh')
                ->join('rt_hotels as h', 'h.id', '=', 'sh.hotel_id')
                ->where('sh.supplier_id', $supplierId)->where('sh.external_hotel_id', $hid)->value('h.name_en');
            $content = app(RateHawkHotelContentService::class);
            $name = self::clean($name)
                ?? self::clean($content->cached($hid, 'en')['name'] ?? null)
                ?? self::clean($content->cached($hid, 'ar')['name'] ?? null);
        } catch (Throwable $error) {
            report($error); // a missing name must never block a draft

            return null;
        }

        return $name;
    }

    private static function clean(mixed $name): ?string
    {
        if (!is_string($name)) {
            return null;
        }
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        return $name === '' ? null : mb_substr($name, 0, 255);
    }
}
