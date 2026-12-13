<?php

namespace Tests\Feature\B2B;

use App\Services\Hotels\HotelCatalogService;
use App\Services\Pricing\HotelPricingService;
use App\Services\Suppliers\RateHawk\RateHawkClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use Tests\Support\B2BBookingApiFixtures;
use Tests\Support\OfflineFixtures;
use Tests\TestCase;

final class OfflineMapTest extends TestCase
{
    use B2BBookingApiFixtures,DatabaseTransactions,OfflineFixtures;

    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        Http::preventStrayRequests();
        config(['services.ratehawk.destination_scope' => 'all']);
    }

    private function fixture(): array
    {
        $company = $this->company();
        [$user,$token] = $this->member($company, 'company_admin');
        $f = $this->offlineOffer($company);

        return [$company, $user, $token, $f];
    }

    private function body(array $f, array $extra = []): array
    {
        return array_replace(['latitude' => 25.2, 'longitude' => 55.3, 'radius' => 5000, 'checkin' => $f['input']['checkin'],
            'checkout' => $f['input']['checkout'], 'residency' => 'eg', 'guests' => $f['input']['rooms']], $extra);
    }

    private function supplier(array $hotels = [], bool $failed = false): void
    {
        $id = $this->supplierId();
        DB::table('rt_supplier_entitlements')->where('supplier_id', $id)->where('channel', 'b2b')->delete();
        DB::table('rt_supplier_entitlements')->insert(['supplier_id' => $id, 'channel' => 'b2b', 'service_type' => 'hotel',
            'is_allowed' => true, 'is_verified' => true, 'valid_from' => now()->subDay()]);
        $client = Mockery::mock(RateHawkClient::class);
        $client->shouldReceive('post')->andReturnUsing(function (string $path, array $payload) use ($hotels, $failed) {
            $this->assertContains($path, ['/api/b2b/v3/search/serp/geo/', '/api/b2b/v3/search/serp/region/']);
            $this->calls[] = ['path' => $path, 'payload' => $payload];

            return $failed ? ['status' => 'error', 'error' => 'test-unavailable'] : ['status' => 'ok', 'data' => ['hotels' => $hotels]];
        });
        $this->app->instance(RateHawkClient::class, $client);
    }

    private function hotel(int $hid, string $meal = 'breakfast'): array
    {
        return ['hid' => $hid, 'id' => 'supplier_'.$hid, 'rates' => [['meal' => $meal, 'daily_prices' => ['50.00'], 'is_package' => false]]];
    }

    private function locate(int $hid): void
    {
        app(HotelCatalogService::class)->persist($hid, 'en', ['name' => 'Supplier Hotel', 'address' => 'Dubai', 'star_rating' => 4,
            'latitude' => 25.2, 'longitude' => 55.3, 'region' => ['country_code' => 'AE', 'name' => 'Dubai']]);
    }

    public function test_mixed_map_preserves_supplier_shape_totals_one_call_and_no_prices(): void
    {
        [$c,$u,$t,$f] = $this->fixture();
        $this->supplier([$this->hotel(8801), $this->hotel(8802)]);
        $this->locate(8801);
        $response = $this->withToken($t)->postJson('/api/v1/b2b/hotels/map', $this->body($f))->assertOk()
            ->assertJsonPath('reference.type', 'place')->assertJsonPath('data.total', 3)->assertJsonPath('data.located', 2)
            ->assertJsonPath('data.without_location', 1)->assertJsonPath('data.partial_results', false);
        $this->assertCount(1, $this->calls);
        $this->assertSame($f['input']['rooms'], $this->calls[0]['payload']['guests']);
        $this->assertSame($f['input']['checkin'], $this->calls[0]['payload']['checkin']);
        $this->assertSame('USD', $this->calls[0]['payload']['currency']);
        $this->assertSame(['hid', 'name', 'stars', 'latitude', 'longitude', 'image', 'address', 'is_favorite'], array_keys($response->json('data.hotels.0')));
        $marker = $response->json('data.hotels.1');
        $this->assertSame('offline:'.$f['property'], $marker['property_key']);
        $this->assertSame($f['property'], $marker['property_id']);
        $this->assertSame($f['offer'], $marker['offer_id']);
        $this->assertNull($marker['hid']);
        foreach (['price_minor', 'net_cents', 'pricing', 'total_cents', 'supplier_deadline'] as $private) {
            $this->assertArrayNotHasKey($private, $marker);
        }
    }

    public function test_card_offers_and_marker_share_identity_and_cheapest_matching_offer(): void
    {
        [$c,$u,$t,$f] = $this->fixture();
        $copy = (array) DB::table('rt_offline_offers')->where('id', $f['offer'])->first();
        $copy['id'] = (string) Str::uuid();
        $copy['board'] = 'nomeal';
        DB::table('rt_offline_offers')->insert($copy);
        foreach (DB::table('rt_offline_prices')->where('offer_id', $f['offer'])->get() as $price) {
            DB::table('rt_offline_prices')->insert(['offer_id' => $copy['id'], 'date' => $price->date, 'net_cents' => 4000]);
        }
        $body = $this->body($f, ['source' => 'offline', 'filters' => ['board' => ['breakfast'], 'stars' => [4], 'hotel_name' => 'contracted', 'area' => 'dubai', 'package_type' => 'without_package']]);
        $search = $this->withToken($t)->postJson('/api/v1/b2b/hotels/search', $body)->assertOk()->json('data.hotels.0');
        $map = $this->postJson('/api/v1/b2b/hotels/map', $body)->assertOk()->assertJsonPath('data.total', 1)->json('data.hotels.0');
        $offers = $this->getJson('/api/v1/b2b/offline-properties/'.$f['property'].'/offers?'.http_build_query($this->body($f)))->assertOk()->json('data');
        foreach (['id', 'property_key', 'property_id', 'offer_id'] as $key) {
            $this->assertSame($search[$key], $map[$key]);
            $this->assertSame($search[$key], collect($offers)->firstWhere('offer_id', $f['offer'])[$key]);
        }
        $body['filters'] = [];
        $this->postJson('/api/v1/b2b/hotels/map', $body)->assertOk()->assertJsonPath('data.hotels.0.offer_id', $copy['id']);
        $this->assertCount(2, $offers);
    }

    public function test_offline_city_area_place_radius_and_no_supplier_calls(): void
    {
        [$c,$u,$t,$f] = $this->fixture();
        $body = $this->body($f, ['source' => 'offline']);
        foreach ([['destination' => 'dubai'], ['area' => 'downtown-dubai', 'destination' => 'dubai']] as $where) {
            $city = $body;
            unset($city['latitude'],$city['longitude'],$city['radius']);
            $city = array_replace($city, $where);
            $this->withToken($t)->postJson('/api/v1/b2b/hotels/map', $city)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.source_status.ratehawk', 'excluded');
        }
        $this->postJson('/api/v1/b2b/hotels/map', array_replace($body, ['latitude' => 24.9, 'radius' => 500]))->assertOk()->assertJsonPath('data.total', 0);
        $this->postJson('/api/v1/b2b/hotels/map', array_replace($body, ['radius' => 499]))->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->postJson('/api/v1/b2b/hotels/map', array_replace($body, ['source' => 'other']))->assertUnprocessable()->assertJsonValidationErrors('source');
    }

    public function test_map_enforces_audience_rooms_dates_stock_and_filters(): void
    {
        [$c,$u,$t,$f] = $this->fixture();
        $body = $this->body($f, ['source' => 'offline']);
        foreach ([['guests' => [['adults' => 3, 'children' => []]]], ['guests' => [['adults' => 2, 'children' => [13]]]], ['filters' => ['stars' => [5]]],
            ['filters' => ['hotel_name' => 'not-present']], ['filters' => ['area' => 'not-present']], ['filters' => ['package_type' => 'with_package']], ['filters' => ['amenities' => ['gym']]]] as $extra) {
            $this->withToken($t)->postJson('/api/v1/b2b/hotels/map', array_replace($body, $extra))->assertOk()->assertJsonPath('data.total', 0);
        }
        DB::table('rt_offline_inventory')->where('room_id', $f['room'])->where('date', $f['input']['checkin'])->update(['remaining' => 0]);
        $this->postJson('/api/v1/b2b/hotels/map', $body)->assertOk()->assertJsonPath('data.total', 0);
        DB::table('rt_offline_inventory')->where('room_id', $f['room'])->update(['remaining' => 1]);
        DB::table('rt_offline_offers')->where('id', $f['offer'])->update(['sell_to' => now()->subDay()->toDateString()]);
        $this->postJson('/api/v1/b2b/hotels/map', $body)->assertOk()->assertJsonPath('data.total', 0);
        DB::table('rt_offline_offers')->where('id', $f['offer'])->update(['sell_to' => now()->addMonth()->toDateString()]);
        $other = $this->company();
        [$otherUser,$otherToken] = $this->member($other, 'company_admin');
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->postJson('/api/v1/b2b/hotels/map', $body)->assertOk()->assertJsonPath('data.total', 0);
        DB::table('rt_offline_offers')->where('id', $f['offer'])->update(['all_companies' => true]);
        app(HotelPricingService::class)->saveRule('royal_b2b', $other, '10', '0');
        $this->postJson('/api/v1/b2b/hotels/map', $body)->assertOk()->assertJsonPath('data.total', 1);
    }

    public function test_region_without_authoritative_center_is_explicit_and_never_guessed(): void
    {
        [$c,$u,$t,$f] = $this->fixture();
        $this->supplier([]);
        $body = $this->body($f, ['destination' => 'region:6053839']);
        unset($body['latitude'],$body['longitude'],$body['radius']);
        $this->withToken($t)->postJson('/api/v1/b2b/hotels/search', $body)->assertOk()->assertJsonPath('data.source_status.offline', 'location_required')->assertJsonPath('data.partial_results', true);
        $this->assertCount(1, $this->calls);
        $this->assertSame('/api/b2b/v3/search/serp/region/', $this->calls[0]['path']);
        $this->postJson('/api/v1/b2b/hotels/map', $body)->assertUnprocessable()->assertJsonPath('code', 'DESTINATION_NOT_MAPPABLE')->assertJsonPath('data.source_status.offline', 'location_required')->assertJsonPath('data.partial_results', true);
        $this->assertCount(1, $this->calls, 'Map must not make any lookup call for an unknown center.');
        $body = $this->body($f, ['destination' => 'region:6053839']);
        $this->postJson('/api/v1/b2b/hotels/search', $body)->assertOk()->assertJsonPath('data.hotels.0.property_id', $f['property'])->assertJsonPath('data.partial_results', false);
        $this->assertSame('/api/b2b/v3/search/serp/region/', $this->calls[1]['path']);
        $this->postJson('/api/v1/b2b/hotels/map', $body)->assertOk()->assertJsonPath('reference.type', 'place')->assertJsonPath('data.hotels.0.property_id', $f['property']);
        $this->assertSame('/api/b2b/v3/search/serp/geo/', $this->calls[2]['path']);
        $this->assertCount(3, $this->calls);
    }

    public function test_supplier_outage_offline_fallback_and_missing_pricing_are_explicit(): void
    {
        [$c,$u,$t,$f] = $this->fixture();
        $this->supplier([], true);
        $this->withToken($t)->postJson('/api/v1/b2b/hotels/map', $this->body($f))->assertOk()->assertJsonPath('data.hotels.0.source', 'offline')
            ->assertJsonPath('data.source_status.ratehawk', 'unavailable')->assertJsonPath('data.partial_results', true);
        $this->assertCount(1, $this->calls);
        $region = $this->body($f, ['destination' => 'region:6053839']);
        unset($region['latitude'],$region['longitude'],$region['radius']);
        $this->postJson('/api/v1/b2b/hotels/search', $region)->assertServiceUnavailable()
            ->assertJsonPath('data.source_status.offline', 'location_required')->assertJsonPath('data.source_status.ratehawk', 'unavailable')->assertJsonPath('data.partial_results', true);
        $this->assertCount(2, $this->calls);
        DB::table('rt_pricing_policies')->where('status', 'active')->update(['effective_at' => now()->addYear()]);
        $this->postJson('/api/v1/b2b/hotels/map', $this->body($f, ['source' => 'offline']))->assertOk()->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.source_status.offline', 'pricing_unavailable')->assertJsonPath('data.partial_results', true);
        $this->assertCount(2, $this->calls);
    }

    public function test_supplier_filters_use_same_rate_and_cached_amenities_without_info_calls(): void
    {
        [$c,$u,$t,$f] = $this->fixture();
        $hotel = $this->hotel(8810);
        $hotel['rates'] = [['meal' => 'breakfast', 'is_package' => false], ['meal' => 'nomeal', 'is_package' => true]];
        $this->supplier([$hotel]);
        $this->locate(8810);
        $this->withToken($t)->postJson('/api/v1/b2b/hotels/map', $this->body($f, ['filters' => ['board' => ['breakfast'], 'package_type' => 'with_package']]))->assertOk()->assertJsonPath('data.total', 0);
        $body = $this->body($f, ['filters' => ['amenities' => ['gym']]]);
        $this->postJson('/api/v1/b2b/hotels/map', $body)->assertOk()->assertJsonPath('data.total', 0)->assertJsonPath('data.source_status.ratehawk', 'filter_data_unavailable')->assertJsonPath('data.partial_results', true);
        Cache::put('ratehawk:hotel-content:sandbox:en:8810', ['amenity_groups' => [['amenities' => ['Fitness centre']]]], 60);
        $this->postJson('/api/v1/b2b/hotels/map', $body)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.hotels.0.hid', 8810)->assertJsonPath('data.partial_results', false);
        $this->assertCount(3,$this->calls);
    }

    public function test_guest_and_unprivileged_access_are_denied(): void
    {
        $c = $this->company();
        $f = $this->offlineOffer($c);
        $this->postJson('/api/v1/b2b/hotels/map',$this->body($f,['source' => 'offline']))->assertUnauthorized();
        [$u,$t] = $this->member($c,'company_employee',[]);
        $this->withToken($t)->postJson('/api/v1/b2b/hotels/map',$this->body($f,['source' => 'offline']))->assertForbidden();
    }
}
