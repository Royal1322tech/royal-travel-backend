<?php

namespace App\Services\Hotels;

use App\Services\Suppliers\RateHawk\RateHawkClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class RateHawkHotelContentService
{
    public function __construct(
        private readonly RateHawkClient $client,
        private readonly HotelCatalogService $catalog,
    ) {
    }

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

        if (config('etg_content.local_reader')) {
            return $this->cached($hid, $language) ?? throw new RuntimeException('Hotel content is unavailable locally.');
        }

        $cacheKey = $this->cacheKey($hid, $language);

        return Cache::remember(
            $cacheKey,
            now()->addHours(24),
            function () use ($hid, $language): array {
                $response = $this->client->post(
                    '/api/b2b/v3/hotel/info/',
                    [
                        'hid' => $hid,
                        'language' => $language,
                    ]
                );

                if (($response['status'] ?? null) !== 'ok') {
                    throw new RuntimeException(
                        'RateHawk hotel content request failed.'
                    );
                }

                $hotel = $response['data'] ?? null;

                if (! is_array($hotel) || $hotel === []) {
                    throw new RuntimeException(
                        'RateHawk returned empty hotel content.'
                    );
                }

                // Write-through to the local catalogue (name search, area map). It reuses
                // this response: no extra supplier call. A failure never breaks content.
                try {
                    $this->catalog->persist($hid, $language, $hotel);
                } catch (Throwable $exception) {
                    report($exception);
                }

                return $hotel;
            }
        );
    }

    /**
     * Local read of hotel content: NEVER calls RateHawk. Tries the requested
     * language, then English (coordinates do not depend on the language).
     * Returns null when nothing usable is cached or the input is invalid.
     */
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
            if (config('etg_content.local_reader')) {
                $stored = DB::table('rt_etg_hotel_content as c')
                    ->join('rt_supplier_hotels as sh', 'sh.id', '=', 'c.mapping_id')
                    ->join('rt_suppliers as s', 's.id', '=', 'sh.supplier_id')
                    ->where('s.code', 'RATEHAWK')->where('sh.external_hotel_id', $hid)
                    ->where('c.environment', config('services.ratehawk.environment'))
                    ->where('c.language', $candidate)->value('c.content');
                if ($stored !== null) {
                    return json_decode($stored, true, flags: JSON_THROW_ON_ERROR);
                }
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
