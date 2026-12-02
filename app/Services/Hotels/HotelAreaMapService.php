<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use App\Services\Suppliers\SupplierEntitlementService;
use Throwable;

/**
 * "Search on map": ONE serp/geo search at the reference point and radius, joined to the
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
        private readonly RateHawkDestinationService $destinations,
    ) {}

    public function map(array $params, string $channel = 'b2b'): array
    {
        if (!$this->entitlements->isAllowed('RATEHAWK', $channel, 'hotel')) {
            return $this->failure('HOTEL_SUPPLIER_UNAVAILABLE', 'Hotel search is currently unavailable.');
        }
        $target = $this->target($params);
        if (isset($target['error'])) {
            return $this->failure($target['error'], $target['message']);
        }
        ['area' => $area, 'reference' => $reference] = $target;
        $language = ($params['language'] ?? 'en') === 'ar' ? 'ar' : 'en';

        try {
            $result = $this->rateHawk->searchByGeo([
                'checkin' => $params['checkin'] ?? null,
                'checkout' => $params['checkout'] ?? null,
                'residency' => $params['residency'] ?? 'eg',
                'language' => $language,
                'guests' => $params['guests'] ?? null,
                'currency' => 'USD',
                'latitude' => $reference['latitude'],
                'longitude' => $reference['longitude'],
                'radius' => (int) round($reference['radius_km'] * 1000),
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
            'reference' => $reference,
            'data' => [
                'hotels' => array_slice($hotels, 0, self::MAX_HOTELS),
                'total' => count($hids),
                'located' => count($hotels),
                'without_location' => count($hids) - count($hotels),
                'truncated' => count($hotels) > self::MAX_HOTELS,
            ],
        ];
    }

    /**
     * A selected point takes precedence over the curated area or city centre. City and area
     * modes keep their existing sandbox restrictions.
     *
     * @return array{area: ?array, reference: array}|array{error: string, message: string}
     */
    private function target(array $params): array
    {
        $areaSlug = is_string($params['area'] ?? null) ? $params['area'] : '';
        $destination = is_string($params['destination'] ?? null) ? $params['destination'] : '';
        if (isset($params['latitude'], $params['longitude'], $params['radius'])) {
            return ['area' => null, 'reference' => [
                'type' => 'place',
                'destination' => $destination !== '' ? $destination : null,
                'latitude' => (float) $params['latitude'],
                'longitude' => (float) $params['longitude'],
                'radius_km' => (int) $params['radius'] / 1000,
            ]];
        }

        if ($areaSlug !== '') {
            $area = $this->areas->find($areaSlug);
            if ($area === null) {
                return ['error' => 'AREA_NOT_FOUND', 'message' => 'Area is not supported.'];
            }
            $city = $destination !== '' ? $this->destinations->city($destination) : null;
            if ($destination !== '' && ($city === null || $city['slug'] !== $area['city'])) {
                return ['error' => 'AREA_NOT_FOUND', 'message' => 'Area does not belong to this destination.'];
            }

            return ['area' => $area, 'reference' => [
                'type' => 'area', 'slug' => $area['slug'], 'city' => $area['city'],
                'name_en' => $area['name_en'], 'name_ar' => $area['name_ar'],
                'latitude' => $area['latitude'], 'longitude' => $area['longitude'], 'radius_km' => $area['radius_km'],
            ]];
        }

        $city = $this->destinations->city($destination);
        if ($city === null) {
            return ['error' => 'DESTINATION_NOT_MAPPABLE', 'message' => 'The map is not available for this destination.'];
        }
        if (self::sandboxRules() && !$city['sandbox']) {
            return ['error' => 'DESTINATION_NOT_MAPPABLE', 'message' => 'The map is not available for this destination.'];
        }

        return ['area' => null, 'reference' => [
            'type' => 'city', 'slug' => $city['slug'], 'city' => $city['slug'],
            'name_en' => $city['name_en'], 'name_ar' => $city['name_ar'],
            'latitude' => $city['latitude'], 'longitude' => $city['longitude'], 'radius_km' => $city['radius_km'],
        ]];
    }

    private static function sandboxRules(): bool
    {
        return HotelAreaService::sandboxOnly() || RateHawkDestinationService::scope() === 'sandbox_known';
    }

    private function failure(string $code, string $message): array
    {
        return ['success' => false, 'code' => $code, 'message' => $message, 'data' => ['hotels' => [], 'total' => 0]];
    }
}
