<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\B2B\Hotels;

use App\Services\Hotels\HotelAreaService;
use App\Services\Hotels\RateHawkDestinationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /api/v1/b2b/hotels/map: the same stay rules as the hotel search, plus a curated area or a destination city. */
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
        return [
            // Either a curated area, or the searched destination (city mode: city centre and radius).
            'destination' => ['required_without:area', 'nullable', 'string', 'max:40', 'regex:' . RateHawkDestinationService::TOKEN_PATTERN],
            'area' => ['required_without:destination', 'nullable', 'string', 'max:60', 'regex:' . HotelAreaService::SLUG_PATTERN,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && app(HotelAreaService::class)->find($value) === null) {
                        $fail('The selected area is not supported.');
                    }
                }],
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
