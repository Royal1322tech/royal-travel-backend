<?php

namespace App\Services\Hotels;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;

class RateHawkHotelContentService
{
    public function getHotel(
        int|string $hid,
        string $language = 'en'
    ): array {
        $hid = trim((string) $hid);
        $language = strtolower(trim($language));

        if ($hid === '' || ! ctype_digit($hid)) {
            throw new InvalidArgumentException(
                'A valid numeric hotel HID is required.'
            );
        }

        if (! in_array($language, ['en', 'ar'], true)) {
            throw new InvalidArgumentException(
                'Unsupported hotel content language.'
            );
        }

        return $this->cached($hid, $language) ?? throw new RuntimeException('Hotel content is unavailable locally.');
    }

    public function cached(int|string $hid, string $language = 'en'): ?array
    {
        $hid = trim((string) $hid);
        $language = strtolower(trim($language));
        if ($hid === '' || ! ctype_digit($hid)) {
            return null;
        }
        $languages = in_array($language, ['en', 'ar'], true) && $language !== 'en'
            ? [$language, 'en']
            : ['en'];

        foreach ($languages as $candidate) {
            $stored = DB::table('rt_etg_hotel_content as c')
                ->join('rt_supplier_hotels as sh', 'sh.id', '=', 'c.mapping_id')
                ->join('rt_suppliers as s', 's.id', '=', 'sh.supplier_id')
                ->where('s.code', 'RATEHAWK')->where('sh.external_hotel_id', $hid)
                ->where('c.environment', config('services.ratehawk.environment'))
                ->where('c.language', $candidate)->value('c.content');
            if ($stored !== null) {
                return json_decode($stored, true, flags: JSON_THROW_ON_ERROR);
            }
            $content = Cache::get($this->cacheKey($hid, $candidate));
            if (is_array($content) && $content !== []) {
                return $content;
            }
        }

        return null;
    }

    private function cacheKey(string $hid, string $language): string
    {
        return sprintf(
            'ratehawk:hotel-content:%s:%s:%s',
            config('services.ratehawk.environment', 'sandbox'),
            $language,
            $hid
        );
    }
}
