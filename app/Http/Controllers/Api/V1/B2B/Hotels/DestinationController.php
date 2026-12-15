<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\B2B\Hotels;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hotels\DestinationSearchRequest;
use App\Services\Hotels\RateHawkDestinationService;
use App\Services\Offline\OfflineCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** GET /api/v1/b2b/destinations?q=&language=&limit= */
final class DestinationController extends Controller
{
    public function __invoke(DestinationSearchRequest $request, RateHawkDestinationService $destinations, OfflineCatalog $offline): JsonResponse
    {
        // Company context must come from the authorization middleware.
        $companyId = $request->attributes->get('authenticated_company_id');
        if (!is_string($companyId) || !Str::isUuid($companyId)) {
            return response()->json([
                'success' => false,
                'code' => 'COMPANY_CONTEXT_MISSING',
                'message' => 'Authenticated company context is required.',
            ], 403);
        }

        $source = $request->validate(['source' => ['sometimes', Rule::in(['mixed', 'offline'])]])['source'] ?? 'mixed';
        [$query, $language, $limit] = $request->searchArguments();
        $properties = $offline->suggestProperties($companyId, $query, $language, $limit, matchLocation: true);
        $result = $source === 'offline' ? null : $destinations->autocomplete($query, $language, $limit);
        if ($result !== null && $properties === []) {
            return DestinationResponse::from($result)->header('Cache-Control', 'private, no-store');
        }

        return response()->json([
            'success' => true,
            'code' => 'OK',
            'scope' => $result['scope'] ?? RateHawkDestinationService::scope(),
            'data' => $result['destinations'] ?? [],
            'offline_properties' => $properties,
            'source_status' => ['ratehawk' => $result === null ? 'excluded' : ($result['success'] ? 'available' : 'unavailable')],
        ])->header('Cache-Control', 'private, no-store');
    }
}
