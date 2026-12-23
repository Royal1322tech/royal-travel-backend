<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local hotel catalogue (rt_hotels + rt_supplier_hotels) populated from locally available RateHawk
 * static content. It never calls the supplier.
 *
 * Used by "Search by hotel name" (suggest) and "Search on map" (coordinates for the
 * hids returned by one serp/geo search).
 */
final class HotelCatalogService
{
    public const SUGGEST_LIMIT = 10;

    /** Hotels further than this from every sandbox destination are hidden in the sandbox. */
    private const SANDBOX_RADIUS_KM = 50.0;

    private ?string $supplierId = null;

    /**
     * Idempotent upsert of one hotel's content. Returns the rt_hotels id, or null when the
     * content is unusable or the RATEHAWK supplier row does not exist.
     */
    public function persist(int|string $hid, string $language, array $content, bool $partial = false): ?string
    {
        $hid = trim((string) $hid);
        $language = $language === 'ar' ? 'ar' : 'en';
        $name = self::text($content['name'] ?? null, 255);
        if (!ctype_digit($hid) || (int) $hid < 1 || $name === null) {
            return null;
        }
        $supplierId = $this->supplierId();
        if ($supplierId === null) {
            return null;
        }

        $latitude = RateHawkPublicHotelProjector::coordinate($content['latitude'] ?? null, 90.0);
        $longitude = RateHawkPublicHotelProjector::coordinate($content['longitude'] ?? null, 180.0);
        if ($latitude === null || $longitude === null) {
            // A half coordinate is useless on a map: keep both or neither.
            $latitude = $longitude = null;
        }
        $stars = is_numeric($content['star_rating'] ?? null) ? (int) round((float) $content['star_rating']) : null;
        $region = is_array($content['region'] ?? null) ? $content['region'] : [];
        $country = is_string($region['country_code'] ?? null) && preg_match('/^[A-Za-z]{2}$/', $region['country_code'])
            ? strtoupper($region['country_code']) : null;
        $closed = ($content['is_closed'] ?? false) === true || ($content['deleted'] ?? false) === true;

        $values = array_filter([
            'latitude' => $latitude,
            'longitude' => $longitude,
            'star_rating' => $stars !== null && $stars >= 0 && $stars <= 5 ? $stars : null,
            'image_url' => self::image($content),
            'hotel_kind' => self::text($content['kind'] ?? null, 50),
            'country_code' => $country,
        ], fn ($value) => $value !== null);
        // Coordinates are cleared together when the supplier no longer sends valid ones.
        if (!$partial || (isset($content['latitude']) && isset($content['longitude']))) {
            $values += ['latitude' => $latitude, 'longitude' => $longitude];
        }
        if (!$partial || $closed || isset($content['is_closed'], $content['deleted'])) {
            $values['status'] = $closed ? 'inactive' : 'active';
        }
        $values['updated_at'] = now();
        $values["name_{$language}"] = $name;
        if (($address = self::text($content['address'] ?? null, 2000)) !== null) {
            $values["address_{$language}"] = $address;
        }
        if ($language === 'en' && ($city = self::text($region['name'] ?? null, 180)) !== null) {
            $values['city_name'] = $city;
        }

        return DB::transaction(function () use ($supplierId, $hid, $values, $name): string {
            // Serialize concurrent writers for the same hid (first insert has no row to lock).
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['rt_hotels:ratehawk:' . $hid]);
            $hotelId = DB::table('rt_supplier_hotels')
                ->where('supplier_id', $supplierId)->where('external_hotel_id', $hid)->value('hotel_id');
            if ($hotelId !== null) {
                DB::table('rt_hotels')->where('id', $hotelId)->update($values);

                return (string) $hotelId;
            }
            $hotelId = (string) Str::uuid();
            // name_en is required: an Arabic-first insert uses the Arabic name until English content arrives.
            DB::table('rt_hotels')->insert(['id' => $hotelId, 'name_en' => $values['name_en'] ?? $name] + $values);
            DB::table('rt_supplier_hotels')->insert([
                'id' => (string) Str::uuid(), 'supplier_id' => $supplierId, 'hotel_id' => $hotelId,
                'external_hotel_id' => $hid, 'mapping_status' => 'mapped',
            ]);

            return $hotelId;
        });
    }

    /**
     * Name suggestions from the local catalogue only. In the sandbox, only hotels near a
     * sandbox destination are returned.
     *
     * @return list<array{hid:int,name:string,address:?string,city:?string,country_code:?string,stars:?int,latitude:?float,longitude:?float,image:?string}>
     */
    public function suggest(string $query, string $language = 'en', int $limit = self::SUGGEST_LIMIT, bool $sandboxOnly = false): array
    {
        $needle = mb_strtolower(trim($query));
        if (mb_strlen($needle) < 2 || ($supplierId = $this->supplierId()) === null) {
            return [];
        }
        $limit = max(1, min(self::SUGGEST_LIMIT, $limit));
        $like = '%' . addcslashes($needle, '\\%_') . '%';
        $prefix = addcslashes($needle, '\\%_') . '%';
        $nameColumn = $language === 'ar' ? 'COALESCE(h.name_ar, h.name_en)' : 'h.name_en';

        $rows = $this->catalogue($supplierId, $sandboxOnly)
            ->where(fn ($q) => $q->whereRaw('lower(h.name_en) LIKE ?', [$like])->orWhereRaw('lower(h.name_ar) LIKE ?', [$like]))
            ->orderByRaw("CASE WHEN lower({$nameColumn}) LIKE ? THEN 0 ELSE 1 END", [$prefix])
            ->orderByRaw("similarity(lower({$nameColumn}), ?) DESC", [$needle])
            ->orderByRaw($nameColumn)
            ->limit($limit)
            ->get();

        return $rows->map(fn ($row) => $this->present($row, $language))->all();
    }

    /**
     * Catalogue rows for the given hids, keyed by hid. Hotels without stored coordinates are omitted.
     *
     * @param list<int> $hids
     * @return array<int, array>
     */
    public function locate(array $hids, string $language = 'en'): array
    {
        $hids = array_values(array_unique(array_filter($hids, fn ($hid) => is_int($hid) && $hid > 0)));
        if ($hids === [] || ($supplierId = $this->supplierId()) === null) {
            return [];
        }
        $located = [];
        foreach (array_chunk($hids, 500) as $chunk) {
            $rows = $this->catalogue($supplierId, false)
                ->whereIn('sh.external_hotel_id', array_map('strval', $chunk))
                ->whereNotNull('h.latitude')->whereNotNull('h.longitude')
                ->get();
            foreach ($rows as $row) {
                $located[(int) $row->external_hotel_id] = $this->present($row, $language);
            }
        }

        return $located;
    }

    /**
     * The hids (of those given) that already have a catalogue row, with or without coordinates.
     *
     * @param list<int> $hids
     * @return list<int>
     */
    public function knownHids(array $hids): array
    {
        $hids = array_values(array_unique(array_filter($hids, fn ($hid) => is_int($hid) && $hid > 0)));
        if ($hids === [] || ($supplierId = $this->supplierId()) === null) {
            return [];
        }
        $known = [];
        foreach (array_chunk($hids, 500) as $chunk) {
            foreach (DB::table('rt_supplier_hotels')->where('supplier_id', $supplierId)
                ->whereIn('external_hotel_id', array_map('strval', $chunk))->pluck('external_hotel_id') as $hid) {
                $known[] = (int) $hid;
            }
        }

        return $known;
    }

    private function catalogue(string $supplierId, bool $sandboxOnly)
    {
        $query = DB::table('rt_hotels as h')
            ->join('rt_supplier_hotels as sh', 'sh.hotel_id', '=', 'h.id')
            ->where('sh.supplier_id', $supplierId)
            ->where('h.status', 'active')
            ->whereRaw("sh.external_hotel_id ~ '^[1-9][0-9]{0,18}$'")
            ->select('sh.external_hotel_id', 'h.name_en', 'h.name_ar', 'h.address_en', 'h.address_ar', 'h.city_name',
                'h.country_code', 'h.star_rating', 'h.latitude', 'h.longitude', 'h.image_url');

        if ($sandboxOnly) {
            $query->whereNotNull('h.latitude')->whereNotNull('h.longitude')->where(function ($q): void {
                foreach (RateHawkDestinationService::sandboxCentres() as $centre) {
                    $dLat = self::SANDBOX_RADIUS_KM / 111.0;
                    $dLng = self::SANDBOX_RADIUS_KM / (111.0 * max(0.01, cos(deg2rad($centre['latitude']))));
                    $q->orWhere(fn ($box) => $box
                        ->whereBetween('h.latitude', [$centre['latitude'] - $dLat, $centre['latitude'] + $dLat])
                        ->whereBetween('h.longitude', [$centre['longitude'] - $dLng, $centre['longitude'] + $dLng]));
                }
            });
        }

        return $query;
    }

    private function present(object $row, string $language): array
    {
        $ar = $language === 'ar';

        return [
            'hid' => (int) $row->external_hotel_id,
            'name' => (string) (($ar ? $row->name_ar : null) ?? $row->name_en),
            'address' => ($ar ? $row->address_ar : null) ?? $row->address_en ?? ($ar ? null : $row->address_ar),
            'city' => $row->city_name,
            'country_code' => $row->country_code !== null ? trim((string) $row->country_code) : null,
            'stars' => $row->star_rating !== null && (int) $row->star_rating > 0 ? (int) $row->star_rating : null,
            'latitude' => $row->latitude !== null ? (float) $row->latitude : null,
            'longitude' => $row->longitude !== null ? (float) $row->longitude : null,
            'image' => $row->image_url,
        ];
    }

    private function supplierId(): ?string
    {
        return $this->supplierId ??= DB::table('rt_suppliers')->where('code', 'RATEHAWK')->value('id');
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function image(array $content): ?string
    {
        $image = $content['images'][0] ?? ($content['images_ext'][0]['url'] ?? null);
        if (!is_string($image)) {
            return null;
        }
        $image = str_replace('{size}', '640x400', $image);

        return str_starts_with($image, 'https://') ? $image : null;
    }
}
