<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use App\Services\Offline\OfflineCatalog;
use App\Services\Suppliers\SupplierEntitlementService;
use Throwable;

/**
 * "Search on map": at most ONE serp/geo search (none for offline-only), joined to the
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

    public function map(array $params, string $channel = 'b2b', ?string $companyId = null): array
    {
        $offlineEnabled = $channel === 'b2b' && $companyId !== null;
        $onlyOffline = $offlineEnabled && ($params['source'] ?? null) === 'offline';
        $target = $this->target($params);
        if (isset($target['error'])) {
            $failure = $this->failure($target['error'], $target['message']);
            if ($offlineEnabled) {
                $failure['data']['source_status'] = ['ratehawk' => 'excluded', 'offline' => ($target['error'] === 'DESTINATION_NOT_MAPPABLE' && str_starts_with($params['destination'] ?? '', 'region:')) ? 'location_required' : 'excluded'];
                $failure['data']['partial_results'] = $failure['data']['source_status']['offline'] === 'location_required';
            }

            return $failure;
        }
        ['area' => $area, 'reference' => $reference] = $target;
        $language = ($params['language'] ?? 'en') === 'ar' ? 'ar' : 'en';

        $sourceStatus = ['ratehawk' => $onlyOffline ? 'excluded' : 'available', 'offline' => $offlineEnabled ? 'available' : 'excluded'];
        $supplierFailure = null;
        $result = ['hotels' => []];
        if (! $onlyOffline && ! $this->entitlements->isAllowed('RATEHAWK', $channel, 'hotel')) {
            $sourceStatus['ratehawk'] = 'unavailable';
            $supplierFailure = 'HOTEL_SUPPLIER_UNAVAILABLE';
        } elseif (! $onlyOffline) {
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
                $sourceStatus['ratehawk'] = 'unavailable';
                $supplierFailure = 'HOTEL_SEARCH_NOT_READY';
            }
        }
        $offline = [];
        if ($offlineEnabled) {
            $offlineParams = array_replace($params, ['latitude' => $reference['latitude'], 'longitude' => $reference['longitude'],
                'radius' => (int) round($reference['radius_km'] * 1000)]);
            $offline = app(OfflineCatalog::class)->propertyCards($companyId, $offlineParams, $sourceStatus['offline']);
        }
        if ($supplierFailure !== null && $offline === []) {
            $failure = $this->failure($supplierFailure, $supplierFailure === 'HOTEL_SUPPLIER_UNAVAILABLE' ? 'Hotel search is currently unavailable.' : 'Hotel search is temporarily unavailable.');
            $failure['data']['source_status'] = $sourceStatus;
            $failure['data']['partial_results'] = true;

            return $failure;
        }
        $filters = $params['filters'] ?? [];
        $filterMetadata = ($filters['stars'] ?? []) !== [] || ($filters['amenities'] ?? []) !== []
            || trim($filters['hotel_name'] ?? '') !== '' || trim($filters['area'] ?? '') !== '';

        $hids = [];
        foreach ($result['hotels'] ?? [] as $hotel) {
            if (! is_array($hotel)) {
                continue;
            }
            if (($filters['board'] ?? []) !== [] || ($filters['package_type'] ?? 'all') !== 'all') {
                $matching = false;
                foreach ($hotel['rates'] ?? [] as $rate) {
                    if (! is_array($rate)) {
                        continue;
                    }
                    if (($filters['board'] ?? []) !== [] && ! in_array(HotelSearchApplicationService::canonicalBoard($rate['meal'] ?? ''), $filters['board'], true)) {
                        continue;
                    }
                    $package = isset($rate['is_package']) && is_bool($rate['is_package']) ? ($rate['is_package'] ? 'with_package' : 'without_package') : null;
                    if (($filters['package_type'] ?? 'all') !== 'all' && $package !== $filters['package_type']) {
                        continue;
                    }
                    $matching = true;
                    break;
                }
                if (! $matching) {
                    continue;
                }
            }
            $hid = is_array($hotel) ? ($hotel['hid'] ?? null) : null;
            if (is_int($hid) && $hid > 0 && ! isset($hids[$hid])) {
                $hids[$hid] = true;
            }
        }
        $hids = array_keys($hids);
        $located = $this->catalog->locate($hids, $language);

        $hotels = [];
        $filteredHids = [];
        foreach ($hids as $hid) {
            if (isset($located[$hid])) {
                $row = $located[$hid];
                if (($filters['stars'] ?? []) !== [] && ! in_array($row['stars'], array_map('intval', $filters['stars']), true)) {
                    continue;
                }
                if (($name = mb_strtolower(trim($filters['hotel_name'] ?? ''))) !== '' && ! str_contains(mb_strtolower($row['name']), $name)) {
                    continue;
                }
                if (($address = mb_strtolower(trim($filters['area'] ?? ''))) !== '' && ! str_contains(mb_strtolower($row['address'] ?? ''), $address)) {
                    continue;
                }
                if (($filters['amenities'] ?? []) !== []) {
                    $content = app(RateHawkHotelContentService::class)->cached($hid, 'en');
                    if ($content === null) {
                        $sourceStatus['ratehawk'] = 'filter_data_unavailable';

                        continue;
                    }
                    if (! HotelSearchApplicationService::matchesAmenities($content, $filters['amenities'])) {
                        continue;
                    }
                }
                $filteredHids[] = $hid;
                $hotels[] = [
                    'hid' => $hid,
                    'name' => $row['name'],
                    'stars' => $row['stars'],
                    'latitude' => $row['latitude'],
                    'longitude' => $row['longitude'],
                    'image' => $row['image'],
                    'address' => $row['address'],
                ];
            } elseif ($filterMetadata) {
                $sourceStatus['ratehawk'] = 'filter_data_unavailable';
            } else {
                $filteredHids[] = $hid;
            }
        }
        $supplierLocated = count($hotels);
        foreach ($offline as $card) {
            // Supplier markers retain their exact existing schema, and map results contain no prices.
            $hotels[] = array_intersect_key($card, array_flip(['id', 'source', 'property_key', 'property_id', 'offer_id', 'hid', 'name', 'stars', 'latitude', 'longitude', 'image', 'address']));
        }

        return [
            'success' => true,
            'code' => 'HOTEL_AREA_MAP',
            'message' => 'Hotels available in the area. Prices are shown on the rooms page.',
            'area' => $area,
            'reference' => $reference,
            'data' => [
                'hotels' => array_slice($hotels, 0, self::MAX_HOTELS),
                'source_status' => $sourceStatus,
                'partial_results' => in_array('unavailable', $sourceStatus, true) || in_array('pricing_unavailable', $sourceStatus, true) || in_array('filter_data_unavailable', $sourceStatus, true),
                'total' => count($filteredHids) + count($offline),
                'located' => count($hotels),
                'without_location' => count($filteredHids) - $supplierLocated,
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
        if (self::sandboxRules() && ! $city['sandbox']) {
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
