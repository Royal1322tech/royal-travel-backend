<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Hotels\HotelAreaService;
use App\Services\Hotels\HotelCatalogService;
use App\Services\Hotels\RateHawkHotelContentService;
use App\Services\Hotels\RateHawkSearchService;
use App\Support\Sleeper;
use App\Services\Suppliers\RateHawk\RateHawkClient;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Fills the hotel catalogue for ONE curated area so "Search on map" can place its hotels.
 *
 * - One serp/geo search (the same one the map makes) for the given stay window → hids.
 * - Hids already in rt_hotels are skipped, so the command can be resumed safely.
 * - For the rest: content already cached is saved without a call; otherwise hotel/info is called
 *   ONE AT A TIME, with a pause between calls (default 2 s), at most --limit (hard cap 100).
 * - It stops at the FIRST 429 and prints how many hids are left.
 * - CLI only, and only with the RateHawk sandbox (staging). Areas come from config/hotel_areas.php
 *   and, in the sandbox, only sandbox-available areas are accepted.
 */
final class WarmHotelArea extends Command
{
    public const HARD_LIMIT = 100;
    private const MAX_CONSECUTIVE_FAILURES = 3;

    protected $signature = 'hotels:warm-area
        {area : Area slug from config/hotel_areas.php (sandbox: downtown-dubai, business-bay, deira, bur-dubai)}
        {--checkin= : Stay start for the serp/geo search (Y-m-d, today or later)}
        {--checkout= : Stay end (Y-m-d, after --checkin)}
        {--residency=eg : Two-letter residency for the search}
        {--adults=2 : Adults in one room for the search}
        {--sleep=2 : Seconds to wait between hotel/info calls (minimum 1)}
        {--limit=100 : Maximum hotel/info calls this run (hard cap 100)}
        {--dry-run : Make the serp/geo search and report, but call no hotel/info and write nothing}';

    protected $description = 'Warm the hotel catalogue for one map area (one serp/geo, throttled hotel/info, stops at the first 429).';

    public function handle(
        HotelAreaService $areas,
        RateHawkSearchService $search,
        RateHawkHotelContentService $content,
        HotelCatalogService $catalog,
        Sleeper $sleeper,
        RateHawkClient $client,
    ): int {
        if (!app()->runningInConsole()) {
            $this->error('hotels:warm-area runs from the command line only.');

            return self::FAILURE;
        }
        if (config('services.ratehawk.environment') !== 'sandbox') {
            $this->error('hotels:warm-area is authorized for the RateHawk sandbox (staging) only.');

            return self::FAILURE;
        }

        $area = $areas->find((string) $this->argument('area'));
        if ($area === null) {
            $this->error('Unknown or unavailable area. Sandbox areas: ' . implode(', ', array_column($areas->all(), 'slug')) . '.');

            return self::FAILURE;
        }
        $checkin = (string) $this->option('checkin');
        $checkout = (string) $this->option('checkout');
        if (!self::isDate($checkin) || !self::isDate($checkout) || $checkin < now()->toDateString() || $checkout <= $checkin) {
            $this->error('Give --checkin and --checkout as Y-m-d, check-in today or later and check-out after it.');

            return self::FAILURE;
        }
        $residency = strtolower((string) $this->option('residency'));
        $adults = filter_var($this->option('adults'), FILTER_VALIDATE_INT);
        $pause = is_numeric($this->option('sleep')) ? (float) $this->option('sleep') : null;
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if (!preg_match('/^[a-z]{2}$/', $residency) || $adults === false || $adults < 1 || $adults > 6
            || $pause === null || $pause < 1 || $pause > 60 || $limit === false || $limit < 1) {
            $this->error('Check --residency (2 letters), --adults (1-6), --sleep (1-60 seconds) and --limit (1 or more).');

            return self::FAILURE;
        }
        $limit = min($limit, self::HARD_LIMIT);
        $dry = (bool) $this->option('dry-run');

        // 1) The same single serp/geo search the map makes.
        try {
            $result = $search->searchByGeo([
                'checkin' => $checkin, 'checkout' => $checkout, 'residency' => $residency, 'language' => 'en',
                'guests' => [['adults' => $adults, 'children' => []]], 'currency' => 'USD',
                'latitude' => $area['latitude'], 'longitude' => $area['longitude'],
                'radius' => (int) round($area['radius_km'] * 1000),
            ]);
        } catch (Throwable $exception) {
            $this->error('serp/geo failed: ' . self::reason($exception) . '. Nothing was fetched.');

            return self::FAILURE;
        }
        $hids = [];
        foreach ($result['hotels'] ?? [] as $hotel) {
            $hid = is_array($hotel) ? ($hotel['hid'] ?? null) : null;
            if (is_int($hid) && $hid > 0) {
                $hids[$hid] = true;
            }
        }
        $hids = array_keys($hids);
        $known = array_flip($catalog->knownHids($hids));
        $missing = array_values(array_filter($hids, fn (int $hid) => !isset($known[$hid])));
        $this->info(sprintf('%s: serp/geo returned %d hotels; %d already in the catalogue; %d to fetch (this run: up to %d, %.1f s apart).',
            $area['slug'], count($hids), count($known), count($missing), $limit, $pause));

        if ($dry) {
            $this->info('Dry run: no hotel/info calls, nothing written.');

            return self::SUCCESS;
        }

        // 2) Missing hids: cached content first (no call), otherwise hotel/info one at a time.
        $saved = $fromCache = $noCoordinates = $failed = $calls = $consecutiveFailures = 0;
        $stoppedBy = null;
        $processed = 0;
        foreach ($missing as $hid) {
            $cached = $content->cached($hid, 'en');
            if ($cached === null && $calls >= $limit) {
                $stoppedBy = 'limit';
                break;
            }
            $processed++;
            if ($cached !== null) {
                $hotel = $cached;
                $fromCache++;
            } else {
                if ($calls > 0) {
                    $sleeper->sleep($pause);
                }
                $calls++;
                try {
                    $response = $client->post('/api/b2b/v3/hotel/info/', ['hid' => (string) $hid, 'language' => 'en']);
                    $hotel = $response['data'] ?? null;
                    if (($response['status'] ?? null) !== 'ok' || !is_array($hotel) || !$hotel) {
                        throw new \RuntimeException('Empty hotel information.');
                    }
                    \Illuminate\Support\Facades\Cache::put("ratehawk:hotel-content:sandbox:en:$hid", $hotel, now()->addDay());
                    $consecutiveFailures = 0;
                } catch (Throwable $exception) {
                    if (self::isRateLimited($exception)) {
                        $processed--; // not done: it is retried on the next run
                        $stoppedBy = '429';
                        break;
                    }
                    $failed++;
                    $this->warn("hid {$hid}: " . self::reason($exception));
                    if (++$consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                        $stoppedBy = 'errors';
                        break;
                    }
                    continue;
                }
            }
            // Idempotent; also covers content that was cached before the write-through existed.
            if ($catalog->persist($hid, 'en', $hotel) === null) {
                $failed++;
                continue;
            }
            $saved++;
            if ($catalog->locate([$hid]) === []) {
                $noCoordinates++;
            }
        }
        $left = count($missing) - $processed;

        $this->info(sprintf('Saved %d hotels (%d from cache, %d hotel/info calls); %d without coordinates; %d failed; %d left.',
            $saved, $fromCache, $calls, $noCoordinates, $failed, $left));
        if ($stoppedBy === '429') {
            $this->warn("Stopped at the first HTTP 429 from RateHawk. {$left} hotels left; run the same command later to resume.");
        } elseif ($stoppedBy === 'limit') {
            $this->warn("Reached --limit={$limit}. {$left} hotels left; run again to continue.");
        } elseif ($stoppedBy === 'errors') {
            $this->warn('Stopped after ' . self::MAX_CONSECUTIVE_FAILURES . " consecutive failures. {$left} hotels left.");
        }

        return $stoppedBy === '429' || $stoppedBy === 'errors' ? self::FAILURE : self::SUCCESS;
    }

    private static function isRateLimited(Throwable $exception): bool
    {
        return str_contains($exception->getMessage(), 'HTTP 429');
    }

    /** A short reason without supplier payloads or credentials. */
    private static function reason(Throwable $exception): string
    {
        return mb_substr(preg_replace('/\s+/', ' ', $exception->getMessage()) ?? 'error', 0, 120);
    }

    private static function isDate(string $value): bool
    {
        try {
            return Carbon::createFromFormat('!Y-m-d', $value)->format('Y-m-d') === $value;
        } catch (Throwable) {
            return false;
        }
    }
}
