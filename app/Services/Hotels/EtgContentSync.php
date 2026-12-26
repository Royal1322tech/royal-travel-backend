<?php

namespace App\Services\Hotels;

use App\Services\Suppliers\RateHawk\ContentApi;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class EtgContentSync
{
    public function __construct(private ContentApi $api, private HotelCatalogService $catalog) {}

    public function run(): string
    {
        if (!config('etg_content.enabled')) {
            return 'Content sync is disabled.';
        }
        $environment = config('etg_content.environment');
        if (!in_array($environment, ['sandbox', 'production'], true)
            || $environment !== config('services.ratehawk.environment')
            || blank(config('etg_content.key_id')) || blank(config('etg_content.api_key'))) {
            throw new RuntimeException('Configure matching supplier environment and Content API credentials.');
        }
        foreach (['interval_ms' => [1, 60000], 'batch_size' => [1, 100], 'pages' => [1, 100],
            'max_ids' => [1, 50000], 'max_rows' => [1, 100000], 'retries' => [0, 4]] as $key => [$min, $max]) {
            if (filter_var(config("etg_content.$key"), FILTER_VALIDATE_INT,
                ['options' => ['min_range' => $min, 'max_range' => $max]]) === false) {
                throw new RuntimeException("Invalid Content API setting: $key.");
            }
        }
        $languages = array_map('trim', explode(',', (string) config('etg_content.languages')));
        if (array_diff($languages, ['en', 'ar']) || $languages !== array_unique($languages)
            || ($environment === 'sandbox' && $languages !== ['en'])) {
            throw new RuntimeException('Configure supported catalogue languages for this environment.');
        }
        sort($languages);
        $filters = json_decode((string) config('etg_content.filters'), true);
        if (!is_array($filters) || empty($filters['country'])
            || array_diff(array_keys($filters), ['country', 'kind', 'serp_filter', 'star_rating', 'supplier_type', 'top', 'preferable'])) {
            throw new RuntimeException('Configure an explicit ETG filter scope including countries.');
        }
        ksort($filters);
        foreach ($filters as $key => &$values) {
            if ($key === 'supplier_type' && in_array($values, ['direct', 'all'], true)) {
                continue;
            }
            if (in_array($key, ['top', 'preferable'], true) && is_bool($values)) {
                continue;
            }
            if (!in_array($key, ['country', 'kind', 'star_rating', 'serp_filter'], true)
                || !is_array($values) || !array_is_list($values) || !$values || count($values) > 250) {
                throw new RuntimeException('Invalid catalogue filter.');
            }
            foreach ($values as $value) {
                if (in_array($key, ['country', 'star_rating'], true) ? !is_int($value) : !is_string($value)) {
                    throw new RuntimeException('Invalid catalogue filter value.');
                }
            }
            $values = array_values(array_unique($values));
            sort($values);
        }
        unset($values);
        $scope = hash('sha256', json_encode([$environment, (string) config('etg_content.key_id'), $filters, $languages], JSON_THROW_ON_ERROR));

        if (!DB::selectOne("SELECT pg_try_advisory_lock(hashtext('rt_etg_content_sync')) AS acquired")->acquired) {
            throw new RuntimeException('Another Content API sync is running.');
        }
        try {
            return $this->sync($scope, $filters, $languages);
        } finally {
            DB::select("SELECT pg_advisory_unlock(hashtext('rt_etg_content_sync'))");
        }
    }

    private function sync(string $scope, array $filters, array $languages): string
    {
        $state = DB::table('rt_etg_sync_progress')->where('scope', $scope)->first();
        $position = $state->position ?? 0;
        if (isset($state->hids)) {
            $hids = json_decode($state->hids, true, flags: JSON_THROW_ON_ERROR);
            $started = $state->started;
        } else {
            // Overlap one second at ETG's strict, second-resolution lower bound.
            $started = now('UTC')->subSecond()->format('Y-m-d H:i:s');
            $available = $this->api->filters();
            foreach (['language' => $languages] + $filters as $key => $values) {
                if (!is_array($values)) {
                    continue;
                }
                $options = $available[$key] ?? [];
                if (in_array($key, ['country', 'language', 'serp_filter'], true)) {
                    $options = array_column($options, 'value');
                }
                if (array_diff($values, $options)) {
                    throw new RuntimeException("ETG did not advertise the configured $key values.");
                }
            }
            if (isset($state->watermark)) {
                $filters['updated_since'] = $state->watermark;
            }
            $hids = $this->api->ids($filters);
            if (!array_is_list($hids) || count($hids) > config('etg_content.max_ids')) {
                throw new RuntimeException('Invalid or oversized HID list. Narrow the configured scope.');
            }
            foreach ($hids as $hid) {
                if (!is_int($hid) || $hid < 1 || $hid > 9999999999) {
                    throw new RuntimeException('Invalid numeric HID.');
                }
            }
            $hids = array_values(array_unique($hids));
            sort($hids, SORT_NUMERIC);
        }

        $count = count($hids);
        $total = $count * count($languages);
        for ($page = 0; $page < config('etg_content.pages'); $page++) {
            $language = $count ? $languages[intdiv($position, $count)] : $languages[0];
            $batch = $count ? array_slice($hids, $position % $count, (int) config('etg_content.batch_size')) : [];
            $hotels = $batch ? $this->api->hotels($batch, $language) : [];
            $received = array_column($hotels, 'hid');
            if (!array_is_list($hotels) || count($received) !== count($hotels)
                || count($received) !== count(array_unique($received)) || array_diff($received, $batch)) {
                throw new RuntimeException('Unexpected hotel content batch.');
            }
            $position += count($batch);
            $done = $position === $total;
            DB::transaction(function () use ($hotels, $language, $done, $scope, $started, $hids, $position) {
                $remaining = (int) config('etg_content.max_rows') - DB::table('rt_etg_hotel_content')->count();
                foreach ($hotels as $hotel) {
                    $this->persist($hotel, $language, $remaining);
                }
                $progress = ['started' => $done ? null : $started, 'position' => $done ? 0 : $position,
                    'hids' => $done ? null : json_encode($hids, JSON_THROW_ON_ERROR)];
                if ($done) {
                    $progress['watermark'] = $started;
                }
                DB::table('rt_etg_sync_progress')->updateOrInsert(['scope' => $scope], $progress);
            });
            if ($done) {
                return 'Content sync complete.';
            }
        }

        return "Page budget reached. Persisted $position of $total translations.";
    }

    private function persist(array $hotel, string $language, int &$remaining): void
    {
        $hid = $hotel['hid'];
        if (!is_int($hid)) {
            throw new RuntimeException('Content HID must be numeric.');
        }
        $environment = config('etg_content.environment');
        $mapping = DB::table('rt_supplier_hotels as sh')->join('rt_suppliers as s', 's.id', '=', 'sh.supplier_id')
            ->where('s.code', 'RATEHAWK')->where('sh.external_hotel_id', (string) $hid);
        $mappingId = $mapping->value('sh.id');
        $key = ['mapping_id' => $mappingId, 'environment' => $environment, 'language' => $language];
        $saved = DB::table('rt_etg_hotel_content')->where($key)->value('content');
        $previous = $saved === null ? [] : json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
        // Missing optional sections retain their last successful value. Explicit empty lists clear a section.
        $hotel = array_filter($hotel, static fn ($value) => $value !== null) + $previous;
        if ($saved !== null && $hotel == $previous) {
            return;
        }
        foreach (['images', 'images_ext', 'room_groups', 'policy_struct', 'description_struct', 'amenity_groups'] as $field) {
            if (isset($hotel[$field]) && (!is_array($hotel[$field]) || !array_is_list($hotel[$field]))) {
                throw new RuntimeException("Invalid hotel content section: $field.");
            }
        }
        $encoded = json_encode($hotel, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($encoded) > 524288 || ($saved === null && --$remaining < 0)) {
            throw new RuntimeException('Local content storage budget exceeded.');
        }
        if ($this->catalog->persist($hid, $language, $hotel, partial: true) === null) {
            throw new RuntimeException('Missing hotel name or RateHawk supplier mapping.');
        }
        $key['mapping_id'] = $mappingId ?? $mapping->value('sh.id');
        DB::table('rt_etg_hotel_content')->updateOrInsert($key, ['content' => $encoded]);
    }
}
