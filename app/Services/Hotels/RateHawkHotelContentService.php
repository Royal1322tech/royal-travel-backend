<?php

namespace App\Services\Hotels;

use App\Services\Suppliers\RateHawk\RateHawkClient;
use Illuminate\Support\Facades\Cache;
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

    /**
     * Retrieve static hotel information from RateHawk.
     *
     * The result is cached to reduce supplier API requests.
     */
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
     * Cache-only read of hotel content: NEVER calls RateHawk. Tries the requested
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
