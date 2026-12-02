<?php

declare(strict_types=1);

namespace Tests\Feature\Hotels;

use App\Models\User;
use App\Services\Hotels\HotelAreaMapService;
use App\Services\Hotels\HotelAreaService;
use App\Services\Hotels\HotelCatalogService;
use App\Services\Hotels\RateHawkHotelContentService;
use App\Services\Suppliers\RateHawk\RateHawkClient;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Hotel catalogue (write-through + seed-from-cache), name suggestions, curated areas and the
 * area map. Every supplier call goes through a recording fake RateHawkClient, so the tests
 * prove how many calls each feature makes (suggest/areas: none; map: one serp/geo).
 */
final class HotelMapSearchTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string, int> supplier path => calls */
    private array $calls = [];

    /** @var list<array> serp/geo payloads */
    private array $geoPayloads = [];

    /** @var array<int, array> hid => hotel/info content */
    private array $content = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test', DB::connection()->getDatabaseName(), 'Isolated test DB required.');
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::flush();
        config(['services.ratehawk.environment' => 'sandbox']);
        // Start from an empty catalogue inside this test's transaction.
        DB::table('rt_supplier_hotels')->delete();
        DB::table('rt_hotels')->whereNotIn('id', DB::table('rt_hotel_booking_details')->whereNotNull('hotel_id')->select('hotel_id'))->delete();
        $this->ratehawkSupplier();
    }

    private function ratehawkSupplier(): string
    {
        $id = DB::table('rt_suppliers')->where('code', 'RATEHAWK')->value('id');
        if ($id === null) {
            $id = (string) Str::uuid();
            DB::table('rt_suppliers')->insert(['id' => $id, 'code' => 'RATEHAWK', 'name' => 'RateHawk', 'status' => 'active', 'adapter_code' => 'RATEHAWK']);
        }
        DB::table('rt_suppliers')->where('id', $id)->update(['status' => 'active']);

        return (string) $id;
    }

    /** @return array{0: string, 1: string} company id, token */
    private function b2bMember(bool $entitled = true): array
    {
        $user = User::factory()->create();
        $companyId = (string) Str::uuid();
        DB::table('rt_companies')->insert(['id' => $companyId, 'legal_name' => 'Map Test Co', 'status' => 'approved']);
        DB::table('rt_company_memberships')->insert([
            'id' => (string) Str::uuid(), 'company_id' => $companyId, 'user_id' => $user->id,
            'role_code' => 'company_admin', 'status' => 'active', 'approved_by' => $user->id, 'approved_at' => now(),
        ]);
        DB::table('rt_user_roles')->insert([
            'user_id' => $user->id, 'company_id' => $companyId,
            'role_id' => DB::table('rt_roles')->where('code', 'company_admin')->where('portal', 'b2b')->value('id'),
        ]);
        DB::table('rt_supplier_entitlements')->where('supplier_id', $this->ratehawkSupplier())->where('channel', 'b2b')->delete();
        if ($entitled) {
            DB::table('rt_supplier_entitlements')->insert([
                'supplier_id' => $this->ratehawkSupplier(), 'channel' => 'b2b', 'service_type' => 'hotel',
                'is_allowed' => true, 'is_verified' => true, 'valid_from' => now()->subDay(),
            ]);
        }

        return [$companyId, $user->createToken('map-test', ['b2b:access', 'company:' . $companyId])->plainTextToken];
    }

    /** Recording fake: serp/geo returns $hids; hotel/info returns $this->content. Anything else fails. */
    private function fakeSupplier(array $hids = []): void
    {
        $test = $this;
        $this->app->instance(RateHawkClient::class, new class ($test, $hids) extends RateHawkClient {
            public function __construct(private readonly object $test, private readonly array $hids) {}

            public function post(string $path, array $payload, int $timeout = 30): array
            {
                $this->test->record($path, $payload);

                return match ($path) {
                    '/api/b2b/v3/search/serp/geo/' => ['status' => 'ok', 'data' => ['hotels' => array_map(
                        fn (int $hid) => ['id' => "hotel_{$hid}", 'hid' => $hid, 'rates' => [['daily_prices' => ['99.00'], 'meal' => 'nomeal']]], $this->hids)]],
                    '/api/b2b/v3/hotel/info/' => ['status' => 'ok', 'data' => $this->test->contentFor((int) $payload['hid'])],
                    default => throw new \LogicException("Unexpected supplier call {$path}"),
                };
            }
        });
    }

    public function record(string $path, array $payload): void
    {
        $this->calls[$path] = ($this->calls[$path] ?? 0) + 1;
        if ($path === '/api/b2b/v3/search/serp/geo/') {
            $this->geoPayloads[] = $payload;
        }
    }

    public function contentFor(int $hid): array
    {
        return $this->content[$hid] ?? throw new \LogicException("No content for {$hid}");
    }

    private function hotelContent(int $hid, string $name, ?float $lat, ?float $lng, array $extra = []): array
    {
        return array_merge([
            'id' => "hotel_{$hid}", 'hid' => $hid, 'name' => $name, 'address' => "{$hid} Test Street",
            'latitude' => $lat, 'longitude' => $lng, 'star_rating' => 4, 'kind' => 'Hotel',
            'images' => ["https://cdn.example.test/{size}/{$hid}.jpg"],
            'region' => ['id' => 6053839, 'name' => 'Dubai', 'country_code' => 'AE', 'type' => 'City'],
        ], $extra);
    }

    private function mapBody(array $overrides = []): array
    {
        return array_merge([
            'area' => 'downtown-dubai', 'checkin' => now()->addDays(30)->toDateString(), 'checkout' => now()->addDays(32)->toDateString(),
            'residency' => 'eg', 'language' => 'en', 'guests' => [['adults' => 2, 'children' => []]],
        ], $overrides);
    }

    private function seedCatalogue(int $hid, string $name, ?float $lat, ?float $lng, array $extra = [], string $language = 'en'): void
    {
        app(HotelCatalogService::class)->persist($hid, $language, $this->hotelContent($hid, $name, $lat, $lng, $extra));
    }

    // ---------- P0: catalogue ----------

    public function test_content_fetch_writes_through_to_the_catalogue_without_an_extra_supplier_call(): void
    {
        $this->content[7001] = $this->hotelContent(7001, 'Write Through Hotel', 25.1972, 55.2744);
        $this->fakeSupplier();

        app(RateHawkHotelContentService::class)->getHotel(7001, 'en');
        app(RateHawkHotelContentService::class)->getHotel(7001, 'en'); // cached: no second call, no error

        $this->assertSame(['/api/b2b/v3/hotel/info/' => 1], $this->calls);
        $row = DB::table('rt_hotels as h')->join('rt_supplier_hotels as sh', 'sh.hotel_id', '=', 'h.id')
            ->where('sh.external_hotel_id', '7001')->first();
        $this->assertSame('Write Through Hotel', $row->name_en);
        $this->assertSame(25.1972, (float) $row->latitude);
        $this->assertSame(55.2744, (float) $row->longitude);
        $this->assertSame(4, (int) $row->star_rating);
        $this->assertSame('https://cdn.example.test/640x400/7001.jpg', $row->image_url);
        $this->assertSame('AE', trim((string) $row->country_code));
        $this->assertSame('Dubai', $row->city_name);
        $this->assertSame('7001 Test Street', $row->address_en);
    }

    public function test_upsert_is_idempotent_and_merges_languages(): void
    {
        $this->seedCatalogue(7002, 'Idempotent Hotel', 25.19, 55.27);
        $this->seedCatalogue(7002, 'Idempotent Hotel', 25.19, 55.27);
        $this->seedCatalogue(7002, 'فندق متكرر', 25.19, 55.27, ['address' => 'شارع الاختبار'], 'ar');

        $this->assertSame(1, DB::table('rt_supplier_hotels')->where('external_hotel_id', '7002')->count());
        $hotelId = DB::table('rt_supplier_hotels')->where('external_hotel_id', '7002')->value('hotel_id');
        $this->assertSame(1, DB::table('rt_hotels')->where('id', $hotelId)->count());
        $row = DB::table('rt_hotels')->where('id', $hotelId)->first();
        $this->assertSame('Idempotent Hotel', $row->name_en);
        $this->assertSame('فندق متكرر', $row->name_ar);
        $this->assertSame('شارع الاختبار', $row->address_ar);
        $this->assertSame('7002 Test Street', $row->address_en);
    }

    public function test_out_of_range_or_partial_coordinates_are_stored_as_null(): void
    {
        $this->seedCatalogue(7003, 'Bad Latitude', 95.0, 55.27);
        $this->seedCatalogue(7004, 'Half Coordinate', 25.19, null);
        $this->seedCatalogue(7005, 'String Coordinates', null, null, ['latitude' => '25.2', 'longitude' => '55.3']);

        $rows = DB::table('rt_hotels as h')->join('rt_supplier_hotels as sh', 'sh.hotel_id', '=', 'h.id')
            ->whereIn('sh.external_hotel_id', ['7003', '7004', '7005'])->pluck('h.latitude', 'sh.external_hotel_id');
        $this->assertNull($rows['7003']);
        $this->assertNull($rows['7004']);
        $this->assertSame(25.2, (float) $rows['7005']);
        // Invalid content is not stored at all.
        $this->assertNull(app(HotelCatalogService::class)->persist(7006, 'en', ['name' => '  ']));
        $this->assertNull(app(HotelCatalogService::class)->persist('abc', 'en', ['name' => 'X']));
    }

    public function test_seed_from_cache_reads_cache_only_and_is_idempotent(): void
    {
        $this->fakeSupplier();
        Cache::put('ratehawk:hotel-content:sandbox:en:7101', $this->hotelContent(7101, 'Cached One', 25.19, 55.27), 3600);
        Cache::put('ratehawk:hotel-content:sandbox:ar:7101', $this->hotelContent(7101, 'مخزن واحد', 25.19, 55.27), 3600);
        Cache::put('ratehawk:hotel-content:sandbox:en:7102', $this->hotelContent(7102, 'Cached Two', 25.20, 55.28), 3600);

        $this->artisan('hotels:seed-from-cache', ['--hid' => ['7101', '7102', '7103'], '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, DB::table('rt_supplier_hotels')->count());

        $this->artisan('hotels:seed-from-cache', ['--hid' => ['7101', '7102', '7103']])
            ->expectsOutputToContain('3 hids, 3 content rows written, 0 skipped, 1 not cached')->assertSuccessful();
        $this->artisan('hotels:seed-from-cache', ['--hid' => ['7101', '7102', '7103']])->assertSuccessful();

        $this->assertSame(2, DB::table('rt_supplier_hotels')->count());
        $this->assertSame('مخزن واحد', DB::table('rt_hotels as h')->join('rt_supplier_hotels as sh', 'sh.hotel_id', '=', 'h.id')
            ->where('sh.external_hotel_id', '7101')->value('h.name_ar'));
        $this->assertSame([], $this->calls, 'seed-from-cache must never call the supplier');
    }

    public function test_seed_from_cache_without_redis_asks_for_hids(): void
    {
        // CI runs with a Redis cache; this case is about a non-Redis store.
        config(['cache.default' => 'array']);
        app('cache')->forgetDriver('array');
        $this->fakeSupplier();
        $this->artisan('hotels:seed-from-cache')->expectsOutputToContain('Pass --hid')->assertSuccessful();
        $this->assertSame([], $this->calls);
    }

    // ---------- P2a: suggestions ----------

    public function test_suggest_returns_local_matches_and_never_calls_the_supplier(): void
    {
        $this->fakeSupplier();
        $this->seedCatalogue(7201, 'Burj View Hotel', 25.1972, 55.2744);
        $this->seedCatalogue(7202, 'Grand Burj Residence', 25.1850, 55.2650);
        $this->seedCatalogue(7203, 'Marina Lights', 25.08, 55.14);
        $this->seedCatalogue(7201, 'فندق إطلالة برج', 25.1972, 55.2744, [], 'ar');
        [, $token] = $this->b2bMember();

        $en = $this->withToken($token)->getJson('/api/v1/b2b/hotels/suggest?q=burj&language=en')->assertOk();
        $this->assertSame([7201, 7202], array_column($en->json('data'), 'hid'), 'prefix match first');
        $this->assertSame('Burj View Hotel', $en->json('data.0.name'));
        $this->assertEqualsWithDelta(25.1972, $en->json('data.0.latitude'), 1e-6);
        $this->assertSame('sandbox_known', $en->json('scope'));

        $ar = $this->withToken($token)->getJson('/api/v1/b2b/hotels/suggest?q=' . urlencode('برج') . '&language=ar')->assertOk();
        $this->assertSame([7201], array_column($ar->json('data'), 'hid'));
        $this->assertSame('فندق إطلالة برج', $ar->json('data.0.name'));

        // Wildcards are literal.
        $this->assertSame([], $this->withToken($token)->getJson('/api/v1/b2b/hotels/suggest?q=%25%25')->assertOk()->json('data'));
        $this->assertSame([], $this->calls, 'suggest must never call the supplier');
    }

    public function test_suggest_validates_input_and_caps_the_limit(): void
    {
        $this->fakeSupplier();
        foreach (range(1, 12) as $i) {
            $this->seedCatalogue(7300 + $i, "Limit Hotel {$i}", 25.19, 55.27);
        }
        [, $token] = $this->b2bMember();

        $this->withToken($token)->getJson('/api/v1/b2b/hotels/suggest?q=a')->assertStatus(422);
        $this->withToken($token)->getJson('/api/v1/b2b/hotels/suggest?q=limit&language=fr')->assertStatus(422);
        $this->withToken($token)->getJson('/api/v1/b2b/hotels/suggest?q=limit&limit=11')->assertStatus(422);
        $this->assertCount(10, $this->withToken($token)->getJson('/api/v1/b2b/hotels/suggest?q=limit')->assertOk()->json('data'));
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson('/api/v1/b2b/hotels/suggest?q=limit')->assertUnauthorized();
        $this->assertSame([], $this->calls);
    }

    public function test_suggest_in_the_sandbox_only_returns_hotels_near_sandbox_destinations(): void
    {
        $this->fakeSupplier();
        $this->seedCatalogue(7401, 'Scope Dubai Hotel', 25.19, 55.27);
        $this->seedCatalogue(7402, 'Scope Cairo Hotel', 30.0566, 31.3301);
        $this->seedCatalogue(7403, 'Scope Unknown Hotel', null, null);
        [, $token] = $this->b2bMember();

        $this->assertSame([7401], array_column($this->withToken($token)->getJson('/api/v1/b2b/hotels/suggest?q=scope')->json('data'), 'hid'));

        config(['services.ratehawk.environment' => 'production']);
        $all = $this->withToken($token)->getJson('/api/v1/b2b/hotels/suggest?q=scope')->assertOk();
        $this->assertSame('all', $all->json('scope'));
        $this->assertEqualsCanonicalizing([7401, 7402, 7403], array_column($all->json('data'), 'hid'));
    }

    // ---------- P3a: areas ----------

    public function test_areas_in_the_sandbox_are_only_the_sandbox_available_ones(): void
    {
        [, $token] = $this->b2bMember();

        $sandbox = $this->withToken($token)->getJson('/api/v1/b2b/hotel-areas?city=dubai')->assertOk();
        $this->assertTrue($sandbox->json('sandbox_only'));
        $this->assertSame(['downtown-dubai', 'business-bay', 'deira', 'bur-dubai'], array_column($sandbox->json('data'), 'slug'));
        $this->assertSame([], $this->withToken($token)->getJson('/api/v1/b2b/hotel-areas?city=cairo')->assertOk()->json('data'));
        $this->assertNull($sandbox->json('data.0.sandbox_available'), 'the flag is internal');

        config(['services.ratehawk.environment' => 'production']);
        $cairo = $this->withToken($token)->getJson('/api/v1/b2b/hotel-areas?city=cairo')->assertOk();
        $this->assertContains('nasr-city', array_column($cairo->json('data'), 'slug'));
        $this->assertSame('مدينة نصر', collect($cairo->json('data'))->firstWhere('slug', 'nasr-city')['name_ar']);
        $this->assertCount(18, $this->withToken($token)->getJson('/api/v1/b2b/hotel-areas')->json('data'));
        $this->withToken($token)->getJson('/api/v1/b2b/hotel-areas?city=' . urlencode('../x'))->assertStatus(422);
    }

    public function test_every_configured_area_is_valid_and_within_radius_bounds(): void
    {
        config(['services.ratehawk.environment' => 'production']);
        $configured = 0;
        foreach (config('hotel_areas.cities') as $city) {
            $configured += count($city['areas']);
        }
        $areas = app(HotelAreaService::class)->all();
        $this->assertCount($configured, $areas, 'no configured area may be silently dropped');
        foreach ($areas as $area) {
            $this->assertGreaterThanOrEqual(HotelAreaService::MIN_RADIUS_KM, $area['radius_km'], $area['slug']);
            $this->assertLessThanOrEqual(HotelAreaService::MAX_RADIUS_KM, $area['radius_km'], $area['slug']);
        }
        // Out-of-bounds entries are ignored rather than sent to the supplier.
        config(['hotel_areas.cities.dubai.areas.too-wide' => ['name_en' => 'Too wide', 'latitude' => 25.2, 'longitude' => 55.3, 'radius_km' => 25, 'sandbox_available' => true]]);
        config(['hotel_areas.cities.dubai.areas.too-small' => ['name_en' => 'Too small', 'latitude' => 25.2, 'longitude' => 55.3, 'radius_km' => 0.1, 'sandbox_available' => true]]);
        $this->assertNull(app(HotelAreaService::class)->find('too-wide'));
        $this->assertNull(app(HotelAreaService::class)->find('too-small'));
    }

    // ---------- P3a: area map ----------

    public function test_map_makes_exactly_one_serp_geo_and_no_hotel_info_call(): void
    {
        $this->seedCatalogue(7501, 'Map Located One', 25.1980, 55.2750);
        $this->seedCatalogue(7502, 'Map Located Two', 25.1900, 55.2700);
        $this->seedCatalogue(7503, 'Map No Coordinates', null, null);
        $this->fakeSupplier([7501, 7502, 7503, 7504, 7501]); // 7504 unknown, 7501 duplicated
        [, $token] = $this->b2bMember();

        $response = $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody())->assertOk();

        $this->assertSame(['/api/b2b/v3/search/serp/geo/' => 1], $this->calls);
        $this->assertSame(25.1972, $this->geoPayloads[0]['latitude']);
        $this->assertSame(55.2744, $this->geoPayloads[0]['longitude']);
        $this->assertSame(3000, $this->geoPayloads[0]['radius']);
        $this->assertSame('USD', $this->geoPayloads[0]['currency']);
        $this->assertSame('HOTEL_AREA_MAP', $response->json('code'));
        $this->assertSame('downtown-dubai', $response->json('area.slug'));
        $this->assertSame([7501, 7502], array_column($response->json('data.hotels'), 'hid'));
        $this->assertSame(['hid', 'name', 'stars', 'latitude', 'longitude', 'image', 'address'], array_keys($response->json('data.hotels.0')));
        $this->assertSame(4, $response->json('data.total'));
        $this->assertSame(2, $response->json('data.located'));
        $this->assertSame(2, $response->json('data.without_location'));
        $this->assertFalse($response->json('data.truncated'));
        $this->assertStringNotContainsString('99.00', $response->getContent(), 'no prices on the map');
    }

    public function test_map_caps_the_hotels_at_200(): void
    {
        $hids = range(80001, 80205);
        $supplier = $this->ratehawkSupplier();
        $hotels = $mappings = [];
        foreach ($hids as $hid) {
            $id = (string) Str::uuid();
            $hotels[] = ['id' => $id, 'name_en' => "Cap {$hid}", 'latitude' => 25.19, 'longitude' => 55.27, 'status' => 'active'];
            $mappings[] = ['id' => (string) Str::uuid(), 'supplier_id' => $supplier, 'hotel_id' => $id, 'external_hotel_id' => (string) $hid, 'mapping_status' => 'mapped'];
        }
        DB::table('rt_hotels')->insert($hotels);
        DB::table('rt_supplier_hotels')->insert($mappings);
        $this->fakeSupplier($hids);
        [, $token] = $this->b2bMember();

        $response = $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody())->assertOk();
        $this->assertCount(HotelAreaMapService::MAX_HOTELS, $response->json('data.hotels'));
        $this->assertSame(205, $response->json('data.located'));
        $this->assertTrue($response->json('data.truncated'));
        $this->assertSame(['/api/b2b/v3/search/serp/geo/' => 1], $this->calls);
    }

    public function test_map_rejects_areas_not_available_in_the_sandbox_without_calling_the_supplier(): void
    {
        $this->fakeSupplier([7601]);
        [, $token] = $this->b2bMember();

        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody(['area' => 'nasr-city']))->assertStatus(422)->assertJsonValidationErrors('area');
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody(['area' => 'dubai-marina']))->assertStatus(422);
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody(['area' => 'nowhere']))->assertStatus(422);
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody(['checkout' => now()->addDays(29)->toDateString()]))->assertStatus(422);
        $this->assertSame([], $this->calls);
    }

    public function test_map_without_entitlement_or_on_supplier_failure_returns_503(): void
    {
        $this->fakeSupplier([7701]);
        [, $token] = $this->b2bMember(entitled: false);
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody())->assertStatus(503)->assertJsonPath('code', 'HOTEL_SUPPLIER_UNAVAILABLE');
        $this->assertSame([], $this->calls);

        [, $token] = $this->b2bMember();
        $this->app->instance(RateHawkClient::class, new class extends RateHawkClient {
            public function __construct() {}

            public function post(string $path, array $payload, int $timeout = 30): array
            {
                return ['status' => 'error', 'error' => 'overloaded'];
            }
        });
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody())->assertStatus(503)->assertJsonPath('code', 'HOTEL_SEARCH_NOT_READY');
    }

    public function test_map_uses_arabic_names_when_available(): void
    {
        $this->seedCatalogue(7801, 'Arabic Map Hotel', 25.1980, 55.2750);
        $this->seedCatalogue(7801, 'فندق الخريطة', 25.1980, 55.2750, [], 'ar');
        $this->seedCatalogue(7802, 'English Only Hotel', 25.1990, 55.2760);
        $this->fakeSupplier([7801, 7802]);
        [, $token] = $this->b2bMember();

        $response = $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody(['language' => 'ar']))->assertOk();
        $this->assertSame(['فندق الخريطة', 'English Only Hotel'], array_column($response->json('data.hotels'), 'name'));
    }

    // ---------- Results map: city mode, reference, default area ----------

    public function test_city_mode_makes_one_serp_geo_at_the_city_centre_and_no_hotel_info(): void
    {
        $this->seedCatalogue(7901, 'City Mode Hotel', 25.2050, 55.2700);
        $this->fakeSupplier([7901, 7902]);
        [, $token] = $this->b2bMember();

        $body = $this->mapBody(['destination' => 'dubai']);
        unset($body['area']);
        $response = $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $body)->assertOk();

        $this->assertSame(['/api/b2b/v3/search/serp/geo/' => 1], $this->calls);
        $this->assertSame(25.2048, $this->geoPayloads[0]['latitude']);
        $this->assertSame(55.2708, $this->geoPayloads[0]['longitude']);
        $this->assertSame(10000, $this->geoPayloads[0]['radius']);
        $this->assertNull($response->json('area'));
        $this->assertSame(['type' => 'city', 'slug' => 'dubai', 'city' => 'dubai', 'name_en' => 'Dubai', 'name_ar' => 'دبي',
            'latitude' => 25.2048, 'longitude' => 55.2708, 'radius_km' => 10], $response->json('reference'));
        $this->assertSame([7901], array_column($response->json('data.hotels'), 'hid'));
        $this->assertSame(1, $response->json('data.without_location'));
    }

    public function test_selected_point_overrides_city_and_area_and_keeps_stay_parameters(): void
    {
        $this->seedCatalogue(7951, 'Near the Selected Point', 25.243, 55.303);
        $this->fakeSupplier([7951]);
        [, $token] = $this->b2bMember();
        $body = $this->mapBody([
            'destination' => 'dubai',
            'latitude' => 25.242,
            'longitude' => 55.302,
            'radius' => 1750,
            'guests' => [['adults' => 2, 'children' => [7]], ['adults' => 1, 'children' => []]],
        ]);

        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $body)
            ->assertOk()
            ->assertJsonPath('area', null)
            ->assertJsonPath('reference', [
                'type' => 'place', 'destination' => 'dubai',
                'latitude' => 25.242, 'longitude' => 55.302, 'radius_km' => 1.75,
            ])
            ->assertJsonPath('data.hotels.0.hid', 7951)
            ->assertJsonPath('data.hotels.0.latitude', 25.243)
            ->assertJsonPath('data.hotels.0.longitude', 55.303);

        $this->assertSame(['/api/b2b/v3/search/serp/geo/' => 1], $this->calls);
        $this->assertSame([
            'checkin' => $body['checkin'],
            'checkout' => $body['checkout'],
            'residency' => 'eg',
            'language' => 'en',
            'guests' => $body['guests'],
            'latitude' => 25.242,
            'longitude' => 55.302,
            'radius' => 1750,
            'currency' => 'USD',
        ], $this->geoPayloads[0]);

        unset($body['area'], $body['destination']);
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $body)
            ->assertOk()
            ->assertJsonPath('reference.destination', null)
            ->assertJsonPath('data.hotels.0.hid', 7951);
    }

    public function test_map_rejects_invalid_or_incomplete_selected_points_without_calling_the_supplier(): void
    {
        $this->fakeSupplier();
        [, $token] = $this->b2bMember();
        $point = ['latitude' => 25.242, 'longitude' => 55.302, 'radius' => 1750];

        foreach ([
            ['latitude', 90.01],
            ['latitude', 'outside'],
            ['longitude', -180.01],
            ['radius', 499],
            ['radius', 10001],
            ['radius', 1750.5],
            ['radius', null],
        ] as [$field, $value]) {
            $body = $this->mapBody([$field => $value] + $point);
            $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $body)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }

        foreach (array_keys($point) as $field) {
            $body = $this->mapBody($point);
            unset($body[$field]);
            $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $body)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }

        $this->assertSame([], $this->calls);
    }

    public function test_hospital_suggestion_details_and_map_use_the_same_session_and_selected_point(): void
    {
        config(['services.google_places.api_key' => 'fake-places-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://places.googleapis.com/v1/places:autocomplete' => Http::response([
                'suggestions' => [['placePrediction' => [
                    'placeId' => 'ChIJ_test_hospital',
                    'structuredFormat' => [
                        'mainText' => ['text' => 'Dubai Hospital'],
                        'secondaryText' => ['text' => 'Al Khaleej Street, Dubai'],
                    ],
                ]]],
            ]),
            'https://places.googleapis.com/v1/places/ChIJ_test_hospital?*' => Http::response([
                'displayName' => ['text' => 'Dubai Hospital'],
                'formattedAddress' => 'Al Khaleej Street, Dubai',
                'location' => ['latitude' => 25.275, 'longitude' => 55.323],
            ]),
        ]);
        $this->seedCatalogue(7952, 'Hotel near Dubai Hospital', 25.276, 55.323);
        $this->fakeSupplier([7952]);
        [, $token] = $this->b2bMember();
        $session = ['destination' => 'dubai', 'language' => 'en', 'session_token' => (string) Str::uuid()];

        $suggestion = $this->withToken($token)
            ->getJson('/api/v1/b2b/places/suggest?' . http_build_query($session + ['q' => 'Dubai Hospital']))
            ->assertOk()
            ->assertJsonPath('code', 'OK')
            ->assertJsonPath('data.0.name', 'Dubai Hospital')
            ->assertJsonPath('data.0.address', 'Al Khaleej Street, Dubai')
            ->json('data.0');

        $place = $this->withToken($token)
            ->getJson('/api/v1/b2b/places/details?' . http_build_query($session + ['place_id' => $suggestion['place_id']]))
            ->assertOk()
            ->assertJsonPath('data.name', 'Dubai Hospital')
            ->assertJsonPath('data.address', 'Al Khaleej Street, Dubai')
            ->json('data');

        Http::assertSentCount(2);
        [$autocomplete, $details] = Http::recorded()->map(fn (array $pair) => $pair[0])->all();
        $this->assertSame('POST', $autocomplete->method());
        $this->assertSame('Dubai Hospital', $autocomplete['input']);
        $this->assertSame('en', $autocomplete['languageCode']);
        $this->assertSame($session['session_token'], $autocomplete['sessionToken']);
        $this->assertEquals([
            'center' => ['latitude' => 25.2048, 'longitude' => 55.2708],
            'radius' => 10000,
        ], $autocomplete['locationRestriction']['circle']);
        $this->assertTrue($autocomplete->hasHeader('X-Goog-Api-Key', 'fake-places-key'));
        $this->assertSame('GET', $details->method());
        $this->assertTrue($details->hasHeader('X-Goog-FieldMask', 'displayName,formattedAddress,location'));
        parse_str(parse_url($details->url(), PHP_URL_QUERY), $detailsQuery);
        $this->assertSame($session['session_token'], $detailsQuery['sessionToken']);

        $body = $this->mapBody([
            'destination' => 'dubai',
            'latitude' => $place['latitude'],
            'longitude' => $place['longitude'],
            'radius' => 1500,
            'guests' => [['adults' => 2, 'children' => [8]], ['adults' => 1, 'children' => []]],
        ]);
        unset($body['area']);

        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $body)
            ->assertOk()
            ->assertJsonPath('reference.type', 'place')
            ->assertJsonPath('reference.latitude', 25.275)
            ->assertJsonPath('reference.longitude', 55.323)
            ->assertJsonPath('data.hotels.0.hid', 7952);

        $this->assertSame(['/api/b2b/v3/search/serp/geo/' => 1], $this->calls);
        foreach (['checkin', 'checkout', 'residency', 'guests', 'latitude', 'longitude', 'radius'] as $field) {
            $this->assertSame($body[$field], $this->geoPayloads[0][$field]);
        }
    }

    public function test_place_routes_reject_invalid_requests_and_require_configuration(): void
    {
        config(['services.google_places.api_key' => null]);
        Http::fake();
        $session = ['destination' => 'dubai', 'session_token' => (string) Str::uuid()];
        $suggest = '/api/v1/b2b/places/suggest?';
        $details = '/api/v1/b2b/places/details?';

        $this->getJson($suggest . http_build_query($session + ['q' => 'hospital']))->assertUnauthorized();
        [, $token] = $this->b2bMember();
        $this->withToken($token)->getJson($suggest . http_build_query($session + ['q' => 'x', 'language' => 'fr']))
            ->assertUnprocessable()->assertJsonValidationErrors(['q', 'language']);
        $this->getJson($details . http_build_query(['destination' => 'dubai', 'place_id' => '../invalid']))
            ->assertUnprocessable()->assertJsonValidationErrors(['place_id', 'session_token']);
        $this->getJson($suggest . http_build_query(['destination' => 'dubai', 'q' => 'hospital', 'session_token' => str_repeat('a', 37)]))
            ->assertUnprocessable()->assertJsonValidationErrors('session_token');
        $this->getJson($suggest . http_build_query(array_replace($session, ['destination' => 'region:6053839', 'q' => 'hospital'])))
            ->assertUnprocessable()->assertJsonPath('code', 'DESTINATION_NOT_MAPPABLE');
        $this->getJson($suggest . http_build_query($session + ['q' => 'hospital']))
            ->assertServiceUnavailable()->assertJsonPath('code', 'PLACES_NOT_CONFIGURED');
        $this->getJson($details . http_build_query($session + ['place_id' => 'ChIJ_test']))
            ->assertServiceUnavailable()->assertJsonPath('code', 'PLACES_NOT_CONFIGURED');
        Http::assertNothingSent();
    }

    public function test_places_report_empty_results_out_of_range_missing_places_and_provider_failure(): void
    {
        config(['services.google_places.api_key' => 'fake-places-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://places.googleapis.com/v1/places:autocomplete' => Http::sequence()
                ->push('{}', 200, ['Content-Type' => 'application/json'])
                ->pushStatus(429)
                ->pushFailedConnection(),
            'https://places.googleapis.com/v1/places/ChIJ_outside?*' => Http::response([
                'displayName' => ['text' => 'Hospital outside the city'],
                'formattedAddress' => 'Outside Dubai',
                'location' => ['latitude' => 25.4, 'longitude' => 55.4],
            ]),
            'https://places.googleapis.com/v1/places/ChIJ_missing?*' => Http::response([], 404),
            'https://places.googleapis.com/v1/places/ChIJ_invalid?*' => Http::response([
                'displayName' => ['text' => 'Invalid location'],
                'location' => ['latitude' => 91, 'longitude' => 55.4],
            ]),
        ]);
        [, $token] = $this->b2bMember();
        $session = ['destination' => 'dubai', 'session_token' => (string) Str::uuid()];
        $suggest = '/api/v1/b2b/places/suggest?' . http_build_query($session + ['q' => 'hospital']);
        $details = '/api/v1/b2b/places/details?' . http_build_query($session) . '&place_id=';

        $this->withToken($token)->getJson($suggest)->assertOk()->assertJsonPath('data', []);
        $this->getJson($details . 'ChIJ_outside')->assertUnprocessable()->assertJsonPath('code', 'PLACE_OUTSIDE_DESTINATION');
        $this->getJson($details . 'ChIJ_missing')->assertNotFound()->assertJsonPath('code', 'PLACE_NOT_FOUND');
        $this->getJson($details . 'ChIJ_invalid')->assertServiceUnavailable()->assertJsonPath('code', 'PLACES_UNAVAILABLE');
        $this->getJson($suggest)->assertServiceUnavailable()->assertJsonPath('code', 'PLACES_UNAVAILABLE');
        $this->getJson($suggest)->assertServiceUnavailable()->assertJsonPath('code', 'PLACES_UNAVAILABLE');
    }

    public function test_place_autocomplete_rate_limit_leaves_details_and_map_available(): void
    {
        config(['services.google_places.api_key' => 'fake-places-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://places.googleapis.com/v1/places:autocomplete' => Http::response([]),
            'https://places.googleapis.com/v1/places/ChIJ_test?*' => Http::response([
                'displayName' => ['text' => 'Hospital'],
                'location' => ['latitude' => 25.205, 'longitude' => 55.271],
            ]),
        ]);
        $this->fakeSupplier();
        [, $token] = $this->b2bMember();
        $session = ['destination' => 'dubai', 'session_token' => (string) Str::uuid()];
        $suggest = '/api/v1/b2b/places/suggest?' . http_build_query($session + ['q' => 'hospital']);

        $this->withToken($token);
        for ($request = 0; $request < 30; $request++) {
            $this->getJson($suggest)->assertOk();
        }
        $this->getJson($suggest)->assertTooManyRequests();
        $this->getJson('/api/v1/b2b/places/details?' . http_build_query($session + ['place_id' => 'ChIJ_test']))
            ->assertOk();
        $this->postJson('/api/v1/b2b/hotels/map', $this->mapBody())->assertOk();
        Http::assertSentCount(31);
    }

    public function test_area_mode_returns_an_area_reference_and_checks_the_destination(): void
    {
        $this->fakeSupplier([]);
        [, $token] = $this->b2bMember();

        $response = $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody(['area' => 'business-bay', 'destination' => 'dubai']))->assertOk();
        $this->assertSame('area', $response->json('reference.type'));
        $this->assertSame('business-bay', $response->json('reference.slug'));
        $this->assertSame('الخليج التجاري', $response->json('reference.name_ar'));
        $this->assertSame(2500, $this->geoPayloads[0]['radius']);
        $this->assertSame(['/api/b2b/v3/search/serp/geo/' => 1], $this->calls);

        // An area of another city is refused without a supplier call.
        $this->calls = [];
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $this->mapBody(['area' => 'business-bay', 'destination' => 'paris']))->assertStatus(422)->assertJsonPath('code', 'AREA_NOT_FOUND');
        $this->assertSame([], $this->calls);
    }

    public function test_city_mode_follows_the_sandbox_rules_and_refuses_regions(): void
    {
        $this->fakeSupplier([]);
        [, $token] = $this->b2bMember();
        $city = function (string $destination) use ($token) {
            $body = $this->mapBody(['destination' => $destination]);
            unset($body['area']);

            return $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $body);
        };

        $city('paris')->assertOk()->assertJsonPath('reference.name_en', 'Paris');
        $city('la')->assertOk()->assertJsonPath('reference.slug', 'los-angeles');
        $city('cairo')->assertStatus(422)->assertJsonPath('code', 'DESTINATION_NOT_MAPPABLE');
        $city('region:6053839')->assertStatus(422)->assertJsonPath('code', 'DESTINATION_NOT_MAPPABLE');
        $city('nowhere')->assertStatus(422);
        $this->assertSame(2, count($this->geoPayloads), 'refused destinations make no supplier call');

        $body = $this->mapBody();
        unset($body['area']);
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/map', $body)->assertStatus(422)->assertJsonValidationErrors(['area', 'destination']);

        config(['services.ratehawk.environment' => 'production', 'services.ratehawk.destination_scope' => 'all']);
        $city('cairo')->assertOk()->assertJsonPath('reference.name_ar', 'القاهرة');
    }

    public function test_areas_return_the_default_area_per_city(): void
    {
        [, $token] = $this->b2bMember();

        $dubai = $this->withToken($token)->getJson('/api/v1/b2b/hotel-areas?city=dubai')->assertOk();
        $this->assertSame(['dubai' => 'downtown-dubai'], $dubai->json('defaults'));
        $this->assertSame(['downtown-dubai'], array_column(array_filter($dubai->json('data'), fn ($a) => $a['is_default']), 'slug'));
        $this->assertSame([], (array) $this->withToken($token)->getJson('/api/v1/b2b/hotel-areas?city=paris')->assertOk()->json('defaults'));

        config(['services.ratehawk.environment' => 'production']);
        $all = $this->withToken($token)->getJson('/api/v1/b2b/hotel-areas')->assertOk();
        $this->assertSame(['dubai' => 'downtown-dubai', 'cairo' => 'downtown-cairo'], $all->json('defaults'));
    }
}
