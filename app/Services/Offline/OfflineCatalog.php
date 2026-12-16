<?php

namespace App\Services\Offline;

use App\Services\Bookings\Deferred\DeferredPayments;
use App\Services\Hotels\HotelSearchApplicationService;
use App\Services\Pricing\HotelPricingService;
use App\Services\Pricing\PricingNotConfiguredException;
use Carbon\CarbonImmutable;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class OfflineCatalog
{
    public function visible(string $company)
    {
        return DB::table('rt_offline_offers as f')->join('rt_offline_rooms as r', 'r.id', '=', 'f.room_id')
            ->join('rt_offline_properties as p', 'p.id', '=', 'r.property_id')->join('rt_hotels as h', 'h.id', '=', 'p.id')
            ->where('p.published', true)->where('f.published', true)
            ->where(fn ($q) => $q->where('f.all_companies', true)->orWhereJsonContains('f.company_ids', $company))
            ->select('f.*', 'r.property_id', 'r.name as room_name', 'r.max_adults', 'r.max_children', 'r.max_child_age',
                'p.kind', 'p.timezone', 'p.description', 'p.phone', 'h.name_en', 'h.address_en', 'h.latitude', 'h.longitude', 'h.star_rating');
    }

    /**
     * Discover published, company-visible properties before dates and occupancy are chosen.
     * Location text is used for matching only. Coordinates identify the property itself.
     */
    public function suggestProperties(string $company, string $query, string $language, int $limit, bool $matchLocation = false): array
    {
        $like = '%'.addcslashes(mb_strtolower(trim($query)), '\\%_').'%';
        $name = $language === 'ar' ? 'coalesce(h.name_ar, h.name_en)' : 'h.name_en';

        return $this->visible($company)
            ->where(function ($filter) use ($like, $matchLocation) {
                $filter->whereRaw('lower(h.name_en) LIKE ?', [$like])->orWhereRaw('lower(h.name_ar) LIKE ?', [$like]);
                if ($matchLocation) {
                    $filter->orWhereRaw('lower(h.city_name) LIKE ?', [$like])
                        ->orWhereRaw('lower(h.address_en) LIKE ?', [$like])
                        ->orWhereRaw('lower(h.address_ar) LIKE ?', [$like]);
                }
            })
            ->select('p.id', 'h.city_name', 'h.country_code', 'h.latitude', 'h.longitude')
            ->selectRaw("$name as name")
            ->selectRaw(($language === 'ar' ? 'coalesce(h.address_ar, h.address_en)' : 'h.address_en').' as address')
            ->distinct()
            ->orderBy('name')->orderBy('p.id')->limit($limit)->get()
            ->map(fn ($property) => [
                'source' => 'offline',
                'property_id' => $property->id,
                'name' => $property->name,
                'address' => $property->address,
                'city' => $property->city_name,
                'country_code' => $property->country_code,
                'latitude' => $property->latitude === null ? null : (float) $property->latitude,
                'longitude' => $property->longitude === null ? null : (float) $property->longitude,
            ])->all();
    }

    public function calculate(string $company, array $data): array
    {
        $data['rooms'] = array_map(fn ($room) => ['adults' => (int) $room['adults'], 'children' => array_map('intval', $room['children'])], $data['rooms']);
        $offer = $this->visible($company)->where('f.id', $data['offer_id'])->firstOrFail();
        $checkin = CarbonImmutable::parse($data['checkin']);
        $checkout = CarbonImmutable::parse($data['checkout']);
        $today = now($offer->timezone)->toDateString();
        abort_unless($today >= $offer->sell_from && $today <= $offer->sell_to && $data['checkin'] >= $today
            && $data['checkin'] >= $offer->stay_from && $data['checkout'] <= $offer->stay_to, 422, 'Offer dates unavailable.');
        foreach ($data['rooms'] as $room) {
            if ($room['adults'] > $offer->max_adults || count($room['children']) > $offer->max_children
                || collect($room['children'])->contains(fn ($age) => $age > $offer->max_child_age)) {
                throw ValidationException::withMessages(['rooms' => 'Room occupancy is unsupported.']);
            }
        }
        $dates = [];
        for ($date = $checkin; $date->lt($checkout); $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }
        abort_unless(count($dates) > 0 && count($dates) <= 60, 422, 'Stay must be 1–60 nights.');
        $net = 0;
        $nightly = [];
        foreach ($dates as $date) {
            $price = DB::table('rt_offline_prices')->where('offer_id', $offer->id)->where('date', $date)->value('net_cents');
            $remaining = DB::table('rt_offline_inventory')->where('room_id', $offer->room_id)->where('date', $date)->value('remaining');
            abort_unless($price !== null && $remaining !== null && $remaining >= count($data['rooms']), 409, 'Offline inventory unavailable.');
            $nightly[] = ['date' => $date, 'net_cents' => (int) $price];
            $net += (int) $price * count($data['rooms']);
        }
        abort_unless($net > 0 && $net <= 100000000, 422, 'Unsupported stay amount.');
        try {
            $pricing = app(HotelPricingService::class)->quoteUsd(bcdiv((string) $net, '100', 2), 'b2b', $company);
        } catch (PricingNotConfiguredException) {
            abort(503, 'OFFLINE_PRICING_UNAVAILABLE');
        }
        $policy = json_decode($offer->policy, true, flags: JSON_THROW_ON_ERROR);
        // Contract cutoff is private. Normalize once; public projection exposes only the Royal cutoff.
        [$supplierDeadline, $royalDeadline] = self::deadlines($policy, $offer->timezone);

        return [
            'offer_id' => $offer->id, 'offer_version' => (int) $offer->version, 'property_id' => $offer->property_id,
            'room_id' => $offer->room_id, 'room_name' => $offer->room_name, 'board' => $offer->board,
            'kind' => $offer->kind, 'hotel_name' => $offer->name_en, 'hotel_address' => $offer->address_en, 'hotel_phone' => $offer->phone,
            'latitude' => $offer->latitude, 'longitude' => $offer->longitude, 'stars' => $offer->star_rating,
            'timezone' => $offer->timezone, 'checkin' => $data['checkin'], 'checkout' => $data['checkout'], 'dates' => $dates,
            'rooms' => $data['rooms'], 'residency' => $data['residency'], 'net_cents' => $net, 'nightly_costs' => $nightly, 'pricing' => $pricing,
            'total_cents' => (int) bcmul($pricing['selling_price'], '100', 0), 'currency' => 'USD', 'policy' => $policy,
            'supplier_deadline' => $supplierDeadline?->toISOString(), 'royal_deadline' => $royalDeadline?->toISOString(),
        ];
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} contract cutoff and the public Royal deadline */
    private static function deadlines(array $policy, string $timezone): array
    {
        $contract = isset($policy['contract_deadline']) ? CarbonImmutable::parse($policy['contract_deadline'], $timezone)->utc() : null;

        return [$contract, $contract?->subHours(48)];
    }

    /** Current contract terms of an offer in snapshot shape, also when it is no longer published. */
    public function currentTerms(string $offerId): array
    {
        $offer = DB::table('rt_offline_offers as f')->join('rt_offline_rooms as r', 'r.id', '=', 'f.room_id')
            ->join('rt_offline_properties as p', 'p.id', '=', 'r.property_id')->where('f.id', $offerId)->firstOrFail(['f.policy', 'p.timezone']);
        $policy = json_decode($offer->policy, true, flags: JSON_THROW_ON_ERROR);
        [$contract, $royal] = self::deadlines($policy, $offer->timezone);

        return ['policy' => $policy, 'supplier_deadline' => $contract?->toISOString(), 'royal_deadline' => $royal?->toISOString()];
    }

    public function quote(string $company, int $user, array $data): array
    {
        $snapshot = $this->calculate($company, $data);
        $id = (string) Str::uuid();
        DB::table('rt_offline_quotes')->insert(['id' => $id, 'company_id' => $company, 'user_id' => $user,
            'offer_id' => $data['offer_id'], 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'expires_at' => now()->addMinutes(15), 'created_at' => now(), 'updated_at' => now()]);

        return ['quote_token' => $id, 'expires_at' => now()->addMinutes(15)->toISOString(),
            'payment_options' => app(DeferredPayments::class)->options('offline', OfflineBooking::policyRecord($snapshot), 'USD')] + $this->publicQuote($snapshot);
    }

    public function publicQuote(array $snapshot): array
    {
        return ['checkin' => $snapshot['checkin'], 'checkout' => $snapshot['checkout'], 'rooms' => $snapshot['rooms'],
            'hotel_name' => $snapshot['hotel_name'], 'room_name' => $snapshot['room_name'], 'board' => $snapshot['board'],
            'source' => 'offline', 'property_id' => $snapshot['property_id'], 'offer_id' => $snapshot['offer_id'],
            'total_minor' => $snapshot['total_cents'], 'currency' => 'USD', 'confirmation_mode' => 'manual',
            'free_cancellation_until' => $snapshot['royal_deadline'], 'terms' => $snapshot['policy']['public_terms'] ?? null,
            'policy_version' => $snapshot['offer_version']];
    }

    /** One cheapest matching offer per property, shared by normal search and map. */
    public function propertyCards(string $company, array $params, ?string &$availability = null): array
    {
        $properties = [];
        $filters = $params['filters'] ?? [];
        foreach ($this->candidates($company, $params, $availability) as $card) {
            if (($filters['package_type'] ?? 'all') === 'with_package' || ($filters['amenities'] ?? []) !== []) {
                continue;
            }
            if (($filters['board'] ?? []) !== [] && ! in_array(HotelSearchApplicationService::canonicalBoard($card['board']), $filters['board'], true)) {
                continue;
            }
            if (($filters['stars'] ?? []) !== [] && ! in_array((int) $card['stars'], array_map('intval', $filters['stars']), true)) {
                continue;
            }
            if (($name = mb_strtolower(trim($filters['hotel_name'] ?? ''))) !== '' && ! str_contains(mb_strtolower($card['name']), $name)) {
                continue;
            }
            if (($area = mb_strtolower(trim($filters['area'] ?? ''))) !== '' && ! str_contains(mb_strtolower($card['address'] ?? ''), $area)) {
                continue;
            }
            $old = $properties[$card['property_id']] ?? null;
            if ($old === null || [$card['price_minor'], $card['offer_id']] < [$old['price_minor'], $old['offer_id']]) {
                $properties[$card['property_id']] = $card;
            }
        }

        return array_values($properties);
    }

    public function candidates(string $company, array $params, ?string &$availability = null): array
    {
        $availability = 'available';
        $query = $this->visible($company);
        if (! empty($params['property_id'])) {
            $query->where('p.id', $params['property_id']);
        }
        if (isset($params['latitude'],$params['longitude'])) {
            $lat = (float) $params['latitude'];
            $lon = (float) $params['longitude'];
            $radius = (int) ($params['radius'] ?? 10000);
            $query->whereRaw('6371000 * 2 * asin(sqrt(least(1.0, power(sin(radians(h.latitude - ?) / 2),2) + cos(radians(?)) * cos(radians(h.latitude)) * power(sin(radians(h.longitude - ?) / 2),2)))) <= ?', [$lat, $lat, $lon, $radius]);
        } elseif (empty($params['property_id'])) {
            $availability = 'location_required';

            // Region IDs cannot be equated to an offline city. Caller must resolve a geographic centre.
            return [];
        }
        $cards = [];
        foreach ($query->get() as $offer) {
            try {
                $snapshot = $this->calculate($company, ['offer_id' => $offer->id, 'checkin' => $params['checkin'],
                    'checkout' => $params['checkout'], 'rooms' => $params['guests'], 'residency' => $params['residency'] ?? 'eg']);
            } catch (HttpExceptionInterface|RecordNotFoundException $e) {
                if ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 503) {
                    $availability = 'pricing_unavailable';
                }

                continue;
            } catch (ValidationException $e) {
                continue;
            }
            $photos = DB::table('rt_offline_photos')->where('property_id', $offer->property_id)->orderBy('created_at')->pluck('id');
            $photo = $photos->first();
            $cards[] = ['id' => 'offline:'.$offer->property_id.':'.$offer->id, 'source' => 'offline', 'property_key' => 'offline:'.$offer->property_id, 'property_id' => $offer->property_id,
                'offer_id' => $offer->id, 'hid' => null, 'name' => $offer->name_en, 'address' => $offer->address_en, 'stars' => $offer->star_rating,
                'latitude' => $offer->latitude === null ? null : (float) $offer->latitude,
                'longitude' => $offer->longitude === null ? null : (float) $offer->longitude, 'board' => $offer->board,
                'description' => $offer->description, 'max_adults' => (int) $offer->max_adults, 'max_children' => (int) $offer->max_children,
                'max_child_age' => (int) $offer->max_child_age, 'room_name' => $offer->room_name, 'kind' => $offer->kind,
                'image' => $photo ? url('/api/v1/b2b/offline-photos/'.$photo) : null,
                'photos' => $photos->map(fn ($id) => ['id' => $id, 'url' => url('/api/v1/b2b/offline-photos/'.$id)])->all(),
                'price_minor' => $snapshot['total_cents'], 'currency' => 'USD', 'booking_enabled' => true,
                'confirmation_mode' => 'manual'];
        }

        return $cards;
    }
}
