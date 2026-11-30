<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;

/**
 * Finds the hids whose RateHawk hotel content is cached (ratehawk:hotel-content:{env}:{lang}:{hid}).
 * Read-only. Returns null when the cache store is not Redis.
 */
final class CachedHotelContentKeys
{
    /** @return list<string>|null */
    public static function hids(string $environment): ?array
    {
        $store = Cache::getStore();
        if (!$store instanceof RedisStore) {
            return null;
        }
        $connection = $store->connection();
        $pattern = '*ratehawk:hotel-content:' . $environment . ':*';
        $client = $connection->client();
        $keys = [];
        if ($client instanceof \Redis) {
            // Native SCAN: the iterator is passed by reference. (Laravel's scan() wrapper passes the
            // cursor by value, so a loop over it stops after the first batch.)
            $iterator = null;
            $rounds = 0;
            do {
                $batch = $client->scan($iterator, $pattern, 1000);
                foreach ((array) $batch as $key) {
                    $keys[] = (string) $key;
                }
            } while ($iterator > 0 && ++$rounds < 100000);
        } else {
            $keys = array_map('strval', (array) $connection->keys($pattern));
        }

        $hids = [];
        foreach ($keys as $key) {
            if (preg_match('/:(?:en|ar):([1-9][0-9]{0,18})$/', $key, $match)) {
                $hids[$match[1]] = true;
            }
        }

        return array_map('strval', array_keys($hids));
    }
}
