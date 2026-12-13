<?php

namespace App\Http\Controllers\Offline;

use App\Http\Controllers\Controller;
use App\Services\Offline\OfflineCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class CatalogController extends Controller
{
    public static function stay(Request $r): array
    {
        return $r->validate(['offer_id' => 'required|uuid', 'checkin' => 'required|date_format:Y-m-d|after_or_equal:today',
            'checkout' => 'required|date_format:Y-m-d|after:checkin', 'residency' => 'required|string|size:2',
            'rooms' => 'required|array|min:1|max:9', 'rooms.*.adults' => 'required|integer|min:1|max:10',
            'rooms.*.children' => 'required|array|max:6', 'rooms.*.children.*' => 'integer|between:0,17']);
    }

    public function quote(Request $r, OfflineCatalog $catalog)
    {
        return response()->json(['data' => $catalog->quote($r->attributes->get('authenticated_company_id'), $r->user()->id, self::stay($r))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function offers(Request $r, string $property, OfflineCatalog $catalog)
    {
        $r->validate(['checkin' => 'required|date_format:Y-m-d|after_or_equal:today', 'checkout' => 'required|date_format:Y-m-d|after:checkin',
            'residency' => 'required|string|size:2', 'guests' => 'required|array|min:1|max:9',
            'guests.*.adults' => 'required|integer|min:1|max:10', 'guests.*.children' => 'required|array|max:6',
            'guests.*.children.*' => 'integer|between:0,17']);
        $company = $r->attributes->get('authenticated_company_id');
        $offer = $catalog->visible($company)->where('p.id', $property)->firstOrFail();
        $params = $r->only(['checkin', 'checkout', 'residency', 'guests']) + ['property_id' => $property,
            'latitude' => $offer->latitude, 'longitude' => $offer->longitude, 'radius' => 1];

        $cards = $catalog->candidates($company, $params, $availability);
        abort_if($availability === 'pricing_unavailable', 503, 'OFFLINE_PRICING_UNAVAILABLE');

        return response()->json(['data' => $cards])->header('Cache-Control', 'private, no-store');
    }

    public function photo(Request $r, string $photo, OfflineCatalog $catalog)
    {
        $row = DB::table('rt_offline_photos')->where('id', $photo)->firstOrFail();
        $catalog->visible($r->attributes->get('authenticated_company_id'))->where('p.id', $row->property_id)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($row->path), 404);

        return Storage::disk('local')->response($row->path, null, ['Content-Type' => $row->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function adminPhoto(string $photo)
    {
        $row = DB::table('rt_offline_photos')->where('id', $photo)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($row->path), 404);

        return Storage::disk('local')->response($row->path, null, ['Content-Type' => $row->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function admin(Request $r)
    {
        $r->validate(['property' => 'nullable|uuid', 'room' => 'nullable|uuid', 'offer' => 'nullable|uuid']);

        return view('admin.offline.catalog', [
            'selectedProperty' => DB::table('rt_offline_properties as p')->join('rt_hotels as h', 'h.id', '=', 'p.id')
                ->where('p.id', $r->query('property'))->select('p.*', 'h.name_en as name', 'h.address_en as address', 'h.latitude', 'h.longitude', 'h.star_rating as stars')->first(),
            'selectedRoom' => DB::table('rt_offline_rooms')->where('id', $r->query('room'))->first(),
            'selectedOffer' => DB::table('rt_offline_offers')->where('id', $r->query('offer'))->first(),
            'calendar' => DB::table('rt_offline_inventory as i')->join('rt_offline_rooms as r', 'r.id', '=', 'i.room_id')
                ->select('i.*', 'r.name')->orderBy('i.date')->limit(200)->get(),
            'photos' => DB::table('rt_offline_photos')->get(),
            'properties' => DB::table('rt_offline_properties as p')->join('rt_hotels as h', 'h.id', '=', 'p.id')->select('p.*', 'h.name_en')->get(),
            'rooms' => DB::table('rt_offline_rooms')->get(), 'offers' => DB::table('rt_offline_offers')->get(),
        ]);
    }

    public function property(Request $r)
    {
        $data = $r->validate(['id' => 'nullable|uuid', 'name' => 'required|string|max:255', 'kind' => 'required|in:hotel,apartment',
            'address' => 'required|string|max:1000', 'latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180',
            'timezone' => 'required|timezone', 'description' => 'nullable|string|max:5000', 'phone' => 'nullable|string|max:40',
            'stars' => 'required|integer|between:0,5', 'published' => 'required|boolean']);
        DB::transaction(function () use ($data, $r) {
            $id = $data['id'] ?? (string) Str::uuid();
            if (! empty($data['id'])) {
                DB::table('rt_offline_properties')->where('id', $id)->lockForUpdate()->firstOrFail();
            }
            DB::table('rt_hotels')->updateOrInsert(['id' => $id], ['name_en' => $data['name'], 'address_en' => $data['address'],
                'latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'star_rating' => $data['stars'], 'updated_at' => now()]);
            DB::table('rt_offline_properties')->updateOrInsert(['id' => $id], array_intersect_key($data, array_flip(['kind', 'timezone', 'description', 'phone', 'published'])) + ['updated_at' => now()]);
            $this->audit($r, 'property.saved', $id, array_diff_key($data, ['id' => true]));
        });

        return back()->with('success', 'Property saved.');
    }

    public function room(Request $r)
    {
        $d = $r->validate(['id' => 'nullable|uuid', 'property_id' => 'required|uuid|exists:rt_offline_properties,id',
            'name' => 'required|string|max:255', 'max_adults' => 'required|integer|between:1,10',
            'max_children' => 'required|integer|between:0,6', 'max_child_age' => 'required|integer|between:0,17']);
        DB::transaction(function () use ($r, $d) {
            $id = $d['id'] ?? (string) Str::uuid();
            if (! empty($d['id'])) {
                $old = DB::table('rt_offline_rooms')->where('id', $id)->lockForUpdate()->firstOrFail();
                abort_unless($old->property_id === $d['property_id'], 422, 'A room cannot change property.');
            }
            unset($d['id']);
            DB::table('rt_offline_rooms')->updateOrInsert(['id' => $id], $d + ['updated_at' => now()]);
            DB::table('rt_offline_offers')->where('room_id', $id)->increment('version');
            $this->audit($r, 'room.saved', $id, $d);
        });

        return back()->with('success', 'Room saved.');
    }

    public function offer(Request $r)
    {
        if ($r->boolean('empty_tiers') && is_array($r->input('policy')) && ! $r->has('policy.tiers')) {
            $r->merge(['policy' => $r->input('policy') + ['tiers' => []]]);
        }
        if (is_string($r->input('policy'))) {
            $r->merge(['policy' => json_decode($r->input('policy'), true)]);
        }
        if ($r->input('company_ids') === null) {
            $r->merge(['company_ids' => []]);
        }
        if (is_string($r->input('company_ids'))) {
            $r->merge(['company_ids' => array_values(array_filter(array_map('trim', explode(',', $r->input('company_ids')))))]);
        }
        $d = $r->validate(['id' => 'nullable|uuid', 'room_id' => 'required|uuid|exists:rt_offline_rooms,id', 'board' => 'required|in:nomeal,breakfast,halfboard,fullboard,allinclusive',
            'sell_from' => 'required|date_format:Y-m-d', 'sell_to' => 'required|date_format:Y-m-d|after_or_equal:sell_from',
            'stay_from' => 'required|date_format:Y-m-d', 'stay_to' => 'required|date_format:Y-m-d|after:stay_from',
            'published' => 'required|boolean', 'all_companies' => 'required|boolean', 'company_ids' => 'present|array',
            'company_ids.*' => 'uuid|distinct|exists:rt_companies,id', 'policy' => 'required|array',
            'policy.contract_deadline' => 'nullable|date', 'policy.public_terms' => 'required|string|max:3000',
            'policy.tiers' => 'present|array', 'policy.tiers.*.start_at' => 'nullable|date', 'policy.tiers.*.end_at' => 'nullable|date',
            'policy.tiers.*.penalty_cents' => 'required|integer|min:0|max:100000000']);
        abort_unless($d['all_companies'] || count($d['company_ids']) > 0, 422, 'Select at least one company.');
        $timezone = DB::table('rt_offline_rooms as r')->join('rt_offline_properties as p', 'p.id', '=', 'r.property_id')->where('r.id', $d['room_id'])->value('p.timezone');
        foreach ($d['policy']['tiers'] as &$tier) {
            foreach (['start_at', 'end_at'] as $boundary) {
                $tier[$boundary] = empty($tier[$boundary]) ? null : CarbonImmutable::parse($tier[$boundary], $timezone)->utc()->toISOString();
            }
            abort_if($tier['start_at'] && $tier['end_at'] && $tier['end_at'] <= $tier['start_at'], 422, 'Penalty end must follow its start.');
        }
        unset($tier);

        DB::transaction(function () use ($d, $r) {
            $id = $d['id'] ?? (string) Str::uuid();
            unset($d['id']);
            if ($old = DB::table('rt_offline_offers')->where('id', $id)->lockForUpdate()->first()) {
                abort_unless($old->room_id === $d['room_id'], 422, 'An offer cannot change room pool.');
                $version = $old->version + 1;
            } else {
                $version = 1;
            }
            $d['company_ids'] = json_encode($d['company_ids'], JSON_THROW_ON_ERROR);
            $d['policy'] = json_encode($d['policy'], JSON_THROW_ON_ERROR);
            DB::table('rt_offline_offers')->updateOrInsert(['id' => $id], $d + ['version' => $version, 'updated_at' => now()]);
            $this->audit($r, 'offer.saved', $id, $d + ['version' => $version]);
        });

        return back()->with('success', 'Offer saved. Pending booking snapshots remain unchanged.');
    }

    public function calendar(Request $r)
    {
        $d = $r->validate(['offer_id' => 'required|uuid|exists:rt_offline_offers,id', 'date' => 'required|date_format:Y-m-d',
            'net_cents' => 'required|integer|min:1|max:100000000', 'remaining' => 'required|integer|min:0|max:10000',
            'expected_remaining' => 'nullable|integer|min:0', 'reason' => 'required|string|max:1000']);
        DB::transaction(function () use ($d, $r) {
            $offer = DB::table('rt_offline_offers')->where('id', $d['offer_id'])->lockForUpdate()->firstOrFail();
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$offer->room_id.':'.$d['date']]);
            $row = DB::table('rt_offline_inventory')->where('room_id', $offer->room_id)->where('date', $d['date'])->lockForUpdate()->first();
            abort_unless($row ? isset($d['expected_remaining']) && (int) $row->remaining === (int) $d['expected_remaining'] : ! isset($d['expected_remaining']), 409, 'Inventory changed; reload before editing.');
            DB::table('rt_offline_inventory')->updateOrInsert(['room_id' => $offer->room_id, 'date' => $d['date']], ['remaining' => $d['remaining']]);
            DB::table('rt_offline_prices')->updateOrInsert(['offer_id' => $offer->id, 'date' => $d['date']], ['net_cents' => $d['net_cents']]);
            DB::table('rt_offline_offers')->where('id', $offer->id)->increment('version');
            $this->audit($r, 'calendar.saved', $offer->id, ['date' => $d['date'], 'previous_remaining' => $row?->remaining, 'remaining' => $d['remaining'], 'net_cents' => $d['net_cents'], 'reason' => $d['reason']]);
        });

        return back()->with('success', 'Nightly cost and room-pool inventory saved.');
    }

    public function upload(Request $r)
    {
        $r->validate(['property_id' => 'required|uuid|exists:rt_offline_properties,id',
            'photo' => 'required|file|image|mimetypes:image/jpeg,image/png,image/webp|max:5120|dimensions:max_width=4000,max_height=4000']);
        $path = $r->file('photo')->store('offline-photos', 'local');
        abort_unless($path, 503, 'Photo storage unavailable.');
        try {
            DB::transaction(function () use ($r, $path) {
                $id = (string) Str::uuid();
                DB::table('rt_offline_photos')->insert(['id' => $id, 'property_id' => $r->input('property_id'),
                    'path' => $path, 'mime' => $r->file('photo')->getMimeType(), 'created_at' => now(), 'updated_at' => now()]);
                $this->audit($r, 'photo.uploaded', $id);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return back()->with('success', 'Photo saved.');
    }

    private function audit(Request $r, string $action, string $id, array $details = []): void
    {
        DB::table('rt_admin_audit_logs')->insert(['actor_user_id' => $r->user()->id, 'action' => 'offline.'.$action,
            'target_type' => 'offline_deal', 'target_id' => $id, 'details' => json_encode($details), 'created_at' => now()]);
    }
}
