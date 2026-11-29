<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use App\Services\Suppliers\SupplierEntitlementService;
use Throwable;

/**
 * "Search on map": ONE serp/geo search at the area centre and radius, joined to the
 * coordinates stored in the local catalogue. Never calls hotel/info and returns no prices.
 * Hotels the supplier returned but whose coordinates are not stored yet are only counted.
 */
final class HotelAreaMapService
{
    public const MAX_HOTELS = 200;

    public function __construct(
        private readonly SupplierEntitlementService $entitlements,
        private readonly RateHawkSearchService $rateHawk,
        private readonly HotelAreaService $areas,
        private readonly HotelCatalogService $catalog,
    ) {}

    public function map(array $params, string $channel = 'b2b'): array
    {
        if (!$this->entitlements->isAllowed('RATEHAWK', $channel, 'hotel')) {
            return $this->failure('HOTEL_SUPPLIER_UNAVAILABLE', 'Hotel search is currently unavailable.');
        }
        $area = $this->areas->find((string) ($params['area'] ?? ''));
        if ($area === null) {
            return $this->failure('AREA_NOT_FOUND', 'Area is not supported.');
        }
        $language = ($params['language'] ?? 'en') === 'ar' ? 'ar' : 'en';

        try {
            $result = $this->rateHawk->searchByGeo([
                'checkin' => $params['checkin'] ?? null,
                'checkout' => $params['checkout'] ?? null,
                'residency' => $params['residency'] ?? 'eg',
                'language' => $language,
                'guests' => $params['guests'] ?? null,
                'currency' => 'USD',
                'latitude' => $area['latitude'],
                'longitude' => $area['longitude'],
                'radius' => (int) round($area['radius_km'] * 1000),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure('HOTEL_SEARCH_NOT_READY', 'Hotel search is temporarily unavailable.');
        }

        $hids = [];
        foreach ($result['hotels'] ?? [] as $hotel) {
            $hid = is_array($hotel) ? ($hotel['hid'] ?? null) : null;
            if (is_int($hid) && $hid > 0 && !isset($hids[$hid])) {
                $hids[$hid] = true;
            }
        }
        $hids = array_keys($hids);
        $located = $this->catalog->locate($hids, $language);

        $hotels = [];
        foreach ($hids as $hid) {
            if (isset($located[$hid])) {
                $row = $located[$hid];
                $hotels[] = [
                    'hid' => $hid,
                    'name' => $row['name'],
                    'stars' => $row['stars'],
                    'latitude' => $row['latitude'],
                    'longitude' => $row['longitude'],
                    'image' => $row['image'],
                    'address' => $row['address'],
                ];
            }
        }

        return [
            'success' => true,
            'code' => 'HOTEL_AREA_MAP',
            'message' => 'Hotels available in the area. Prices are shown on the rooms page.',
            'area' => $area,
            'data' => [
                'hotels' => array_slice($hotels, 0, self::MAX_HOTELS),
                'total' => count($hids),
                'located' => count($hotels),
                'without_location' => count($hids) - count($hotels),
                'truncated' => count($hotels) > self::MAX_HOTELS,
            ],
        ];
    }

    private function failure(string $code, string $message): array
    {
        return ['success' => false, 'code' => $code, 'message' => $message, 'data' => ['hotels' => [], 'total' => 0]];
    }
}
