<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\B2B\Hotels;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\B2B\Hotels\HotelAreaMapRequest;
use App\Services\Hotels\HotelAreaMapService;
use App\Services\Hotels\HotelAreaService;
use App\Services\Hotels\HotelCatalogService;
use App\Services\Hotels\RateHawkDestinationService;
use App\Services\Offline\OfflineCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * "Search by hotel name" and "Search on map" (B2B). Suggestions and areas never call the
 * supplier; mixed maps make at most one serp/geo search and no hotel/info calls; offline-only maps make none.
 */
final class HotelMapSearchController extends Controller
{
    /** GET /api/v1/b2b/hotels/suggest?q=&language=&limit= */
    public function suggest(Request $request, HotelCatalogService $catalog, OfflineCatalog $offline): JsonResponse
    {
        if (is_string($q = $request->query('q'))) {
            $request->merge(['q' => trim($q)]);
        }
        $data = $request->validate([
            'q' => ['required', 'string', 'min:' . RateHawkDestinationService::MIN_QUERY, 'max:' . RateHawkDestinationService::MAX_QUERY],
            'language' => ['sometimes', Rule::in(['en', 'ar'])],
            'limit' => ['sometimes', 'integer', 'between:1,' . HotelCatalogService::SUGGEST_LIMIT],
            'source' => ['sometimes', Rule::in(['mixed', 'offline'])],
        ]);
        $language = $data['language'] ?? 'en';
        $sandbox = HotelAreaService::sandboxOnly();
        $limit = (int) ($data['limit'] ?? HotelCatalogService::SUGGEST_LIMIT);
        $hotels = ($data['source'] ?? 'mixed') === 'offline' ? [] : $catalog->suggest($data['q'], $language, $limit, $sandbox);
        if (count($hotels) < $limit) {
            $hotels = array_merge($hotels, $offline->suggestProperties(
                $request->attributes->get('authenticated_company_id'), $data['q'], $language, $limit - count($hotels),
            ));
        }

        return response()->json([
            'success' => true,
            'code' => 'OK',
            'scope' => $sandbox ? 'sandbox_known' : 'all',
            'data' => $hotels,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** GET /api/v1/b2b/hotel-areas?city= */
    public function areas(Request $request, HotelAreaService $areas): JsonResponse
    {
        $data = $request->validate(['city' => ['sometimes', 'string', 'max:60', 'regex:' . HotelAreaService::SLUG_PATTERN]]);

        return response()->json([
            'success' => true,
            'code' => 'OK',
            'sandbox_only' => HotelAreaService::sandboxOnly(),
            'data' => array_map(function (array $area): array {
                unset($area['sandbox_available']);

                return $area;
            }, $list = $areas->all($data['city'] ?? null)),
            // The preselected area per city (only when that area is offered here).
            'defaults' => (object) array_column(array_filter($list, fn (array $area) => $area['is_default']), 'slug', 'city'),
        ]);
    }

    /** POST /api/v1/b2b/hotels/map */
    public function map(HotelAreaMapRequest $request, HotelAreaMapService $map): JsonResponse
    {
        $companyId = $request->attributes->get('authenticated_company_id');
        if (!is_string($companyId) || !Str::isUuid($companyId)) {
            return response()->json(['success' => false, 'code' => 'COMPANY_CONTEXT_MISSING', 'message' => 'Authenticated company context is required.'], 403);
        }
        $result = $map->map($request->validated(), 'b2b', $companyId);
        $status = match ($result['code'] ?? null) {
            'HOTEL_SUPPLIER_UNAVAILABLE', 'HOTEL_SEARCH_NOT_READY' => 503,
            'AREA_NOT_FOUND', 'DESTINATION_NOT_MAPPABLE' => 422,
            default => ($result['success'] ?? false) === true ? 200 : 500,
        };

        if (($result['success'] ?? false) === true) {
            $result['data']['hotels'] = app(\App\Services\Hotels\B2BHotelFavoriteService::class)->flags($request, $result['data']['hotels']);
        }
        return response()->json($result, $status)->header('Cache-Control', 'private, no-store');
    }
}
