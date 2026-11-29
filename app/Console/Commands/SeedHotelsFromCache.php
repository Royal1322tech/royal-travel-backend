<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Hotels\HotelCatalogService;
use Illuminate\Cache\RedisStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Fills the local hotel catalogue (rt_hotels + rt_supplier_hotels) from hotel/info content
 * that is ALREADY in the cache. It never calls RateHawk: content is read cache-only.
 *
 * Hids come from --hid, or are discovered by scanning the Redis cache for the current
 * RateHawk environment's content keys. Safe to re-run (idempotent upsert).
 */
final class SeedHotelsFromCache extends Command
{
    protected $signature = 'hotels:seed-from-cache
        {--hid=* : Only these hids (otherwise discovered from the Redis cache)}
        {--dry-run : Report what would be written, write nothing}';

    protected $description = 'Seed rt_hotels from cached RateHawk hotel content (no supplier calls).';

    public function handle(HotelCatalogService $catalog): int
    {
        $hids = array_values(array_unique(array_filter(
            array_map(fn ($hid) => trim((string) $hid), (array) $this->option('hid')),
            fn (string $hid) => ctype_digit($hid) && (int) $hid > 0,
        )));
        if ($hids === []) {
            $hids = $this->discoverCachedHids();
            if ($hids === null) {
                $this->warn('The cache store is not Redis, so hids cannot be discovered. Pass --hid=<hid>.');

                return self::SUCCESS;
            }
        }

        $dry = (bool) $this->option('dry-run');
        $written = $missing = $skipped = 0;
        foreach ($hids as $hid) {
            $any = false;
            // English first: it sets name_en and the city; Arabic then adds name_ar and address_ar.
            foreach (['en', 'ar'] as $language) {
                $cached = $this->cachedExactly($hid, $language);
                if ($cached === null) {
                    continue;
                }
                $any = true;
                if ($dry) {
                    continue;
                }
                try {
                    $catalog->persist($hid, $language, $cached) !== null ? $written++ : $skipped++;
                } catch (Throwable $exception) {
                    report($exception);
                    $skipped++;
                }
            }
            if (!$any) {
                $missing++;
            }
        }

        $this->info(sprintf('%s: %d hids, %d content rows written, %d skipped, %d not cached.',
            $dry ? 'Dry run' : 'Done', count($hids), $written, $skipped, $missing));

        return self::SUCCESS;
    }

    /** Cache-only read of one language (no English fallback here, so each language is written once). */
    private function cachedExactly(string $hid, string $language): ?array
    {
        $value = Cache::get(sprintf('ratehawk:hotel-content:%s:%s:%s',
            config('services.ratehawk.environment', 'sandbox'), $language, $hid));

        return is_array($value) && $value !== [] ? $value : null;
    }

    /** @return list<string>|null hids found in the Redis cache, or null when the store is not Redis */
    private function discoverCachedHids(): ?array
    {
        $store = Cache::getStore();
        if (!$store instanceof RedisStore) {
            return null;
        }
        $environment = (string) config('services.ratehawk.environment', 'sandbox');
        $pattern = '*ratehawk:hotel-content:' . $environment . ':*';
        $connection = $store->connection();
        $hids = [];
        $cursor = null;
        do {
            $result = $connection->scan($cursor ?? 0, ['match' => $pattern, 'count' => 500]);
            if ($result === false || !is_array($result)) {
                break;
            }
            [$cursor, $keys] = $result;
            foreach ((array) $keys as $key) {
                if (preg_match('/:(?:en|ar):([1-9][0-9]{0,18})$/', (string) $key, $match)) {
                    $hids[$match[1]] = true;
                }
            }
        } while ((string) $cursor !== '0' && $cursor !== 0);

        return array_map('strval', array_keys($hids));
    }
}
