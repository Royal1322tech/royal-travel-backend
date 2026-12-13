<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\B2B\Hotels;

use App\Http\Requests\Api\V1\B2C\Hotels\HotelSearchRequest;
use App\Services\Hotels\HotelAreaService;
use App\Services\Hotels\RateHawkDestinationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /api/v1/b2b/hotels/map: the same stay rules as the hotel search, from a selected point, curated area, or destination city. */
final class HotelAreaMapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth:sanctum + b2b.api.permission:hotels.view on the route
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (['area', 'destination', 'residency', 'language'] as $field) {
            if (is_string($value = $this->input($field))) {
                $normalized[$field] = strtolower(trim($value));
            }
        }
        $this->merge($normalized);
    }

    public function rules(): array
    {
        return array_filter((new HotelSearchRequest)->rules(),
            fn ($key) => str_starts_with($key, 'filters'), ARRAY_FILTER_USE_KEY) + [
                'source' => ['sometimes', Rule::in(['mixed', 'offline'])],
                // Require an area or destination when there is no selected point.
                'destination' => ['required_without_all:area,latitude,longitude,radius', 'nullable', 'string', 'max:40', 'regex:'.RateHawkDestinationService::TOKEN_PATTERN],
                'area' => ['required_without_all:destination,latitude,longitude,radius', 'nullable', 'string', 'max:60', 'regex:'.HotelAreaService::SLUG_PATTERN,
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if (is_string($value) && app(HotelAreaService::class)->find($value) === null) {
                            $fail('The selected area is not supported.');
                        }
                    }],
                'latitude' => ['required_with:longitude,radius', 'numeric', 'between:-90,90'],
                'longitude' => ['required_with:latitude,radius', 'numeric', 'between:-180,180'],
                'radius' => [
                    'required_with:latitude,longitude',
                    'integer',
                    'between:'.(int) (HotelAreaService::MIN_RADIUS_KM * 1000).','.(int) (HotelAreaService::MAX_RADIUS_KM * 1000),
                ],
                'checkin' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
                'checkout' => ['required', 'date_format:Y-m-d', 'after:checkin'],
                'residency' => ['required', 'string', 'size:2', 'regex:/^[a-z]{2}$/'],
                'language' => ['sometimes', Rule::in(['en', 'ar'])],
                'guests' => ['required', 'array', 'min:1', 'max:9'],
                'guests.*' => ['required', 'array:adults,children'],
                'guests.*.adults' => ['required', 'integer', 'between:1,6'],
                'guests.*.children' => ['present', 'array', 'max:4'],
                'guests.*.children.*' => ['required', 'integer', 'between:0,17'],
            ];
    }
}
