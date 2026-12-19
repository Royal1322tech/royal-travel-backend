<?php

declare(strict_types=1);

namespace Tests\Feature\Hotels;

use App\Models\User;
use App\Services\Hotels\RateHawkHotelContentService;
use App\Services\Hotels\RateHawkPublicHotelProjector;
use App\Services\Suppliers\RateHawk\RateHawkClient;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "View location" coordinates on B2B search cards and the rooms response.
 * Coordinates must come only from hotel content that is already loaded or cached:
 * these tests count every supplier call through a recording fake RateHawkClient.
 */
final class HotelViewLocationTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string, int> supplier path => calls */
    private array $calls = [];

    /** @var array<int, array> hid => hotel/info content */
    private array $content = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test', DB::connection()->getDatabaseName(), 'Isolated test DB required.');
        $this->seed(RolesAndPermissionsSeeder::class);
        Cache::flush();
        config(['services.ratehawk.environment' => 'sandbox']);
    }

    /** @return array{0: string, 1: string} company id, token */
    private function b2bMember(): array
    {
        $user = User::factory()->create();
        $companyId = (string) Str::uuid();
        DB::table('rt_companies')->insert(['id' => $companyId, 'legal_name' => 'Location Test Co', 'status' => 'approved']);
        DB::table('rt_company_memberships')->insert([
            'id' => (string) Str::uuid(), 'company_id' => $companyId, 'user_id' => $user->id,
            'role_code' => 'company_admin', 'status' => 'active', 'approved_by' => $user->id, 'approved_at' => now(),
        ]);
        DB::table('rt_user_roles')->insert([
            'user_id' => $user->id, 'company_id' => $companyId,
            'role_id' => DB::table('rt_roles')->where('code', 'company_admin')->where('portal', 'b2b')->value('id'),
        ]);
        $supplier = DB::table('rt_suppliers')->where('code', 'RATEHAWK')->value('id') ?? tap((string) Str::uuid(), fn ($id) =>
            DB::table('rt_suppliers')->insert(['id' => $id, 'code' => 'RATEHAWK', 'name' => 'RateHawk', 'status' => 'active']));
        DB::table('rt_suppliers')->where('id', $supplier)->update(['status' => 'active']);
        DB::table('rt_supplier_entitlements')->insert([
            'supplier_id' => $supplier, 'channel' => 'b2b', 'service_type' => 'hotel',
            'is_allowed' => true, 'is_verified' => true, 'valid_from' => now()->subDay(),
        ]);

        return [$companyId, $user->createToken('location-test', ['b2b:access', 'company:' . $companyId])->plainTextToken];
    }

    private function rate(string $hash): array
    {
        return [
            'room_name' => 'Deluxe King', 'book_hash' => $hash, 'match_hash' => 'm-' . $hash,
            'daily_prices' => ['50.00', '50.00'], 'meal' => 'nomeal',
            'payment_options' => ['payment_types' => [[
                'type' => 'deposit', 'amount' => '100.00', 'currency_code' => 'USD',
                'show_amount' => '100.00', 'show_currency_code' => 'USD',
                'vat_data' => ['included' => false, 'applied' => false], 'tax_data' => [],
            ]]],
        ];
    }

    /** Recording fake: serp/geo returns $hids; hotel/info returns $this->content; hp returns one rate. */
    private function fakeSupplier(array $hids): void
    {
        $test = $this;
        $this->app->instance(RateHawkClient::class, new class ($test, $hids) extends RateHawkClient {
            public function __construct(private readonly object $test, private readonly array $hids) {}

            public function post(string $path, array $payload, int $timeout = 30): array
            {
                $this->test->record($path);

                return match ($path) {
                    '/api/b2b/v3/search/serp/geo/' => ['status' => 'ok', 'data' => ['hotels' => array_map(
                        fn (int $hid) => ['id' => "hotel_{$hid}", 'hid' => $hid, 'rates' => [$this->test->rateFor($hid)]], $this->hids)]],
                    '/api/b2b/v3/hotel/info/' => ['status' => 'ok', 'data' => $this->test->contentFor((int) $payload['hid'])],
                    '/api/b2b/v3/search/hp/' => ['status' => 'ok', 'data' => ['hotels' => [[
                        'id' => 'hotel', 'hid' => (int) $payload['hid'], 'rates' => [$this->test->rateFor((int) $payload['hid'])]]]]],
                    default => throw new \LogicException("Unexpected supplier call {$path}"),
                };
            }
        });
    }

    public function record(string $path): void
    {
        $this->calls[$path] = ($this->calls[$path] ?? 0) + 1;
    }

    public function rateFor(int $hid): array
    {
        return $this->rate('h-rate-' . $hid);
    }

    public function contentFor(int $hid): array
    {
        return $this->content[$hid] ?? ['name' => "Hotel {$hid}", 'address' => 'Somewhere'];
    }

    private function searchBody(array $extra = []): array
    {
        return $extra + [
            'checkin' => now()->addDays(10)->toDateString(),
            'checkout' => now()->addDays(12)->toDateString(),
            'residency' => 'eg',
            'latitude' => 25.2048,
            'longitude' => 55.2708,
            'guests' => [['adults' => 2, 'children' => []]],
        ];
    }

    private function roomsBody(array $extra = []): array
    {
        return $extra + [
            'checkin' => now()->addDays(10)->toDateString(),
            'checkout' => now()->addDays(12)->toDateString(),
            'residency' => 'eg',
            'currency' => 'USD',
            'guests' => [['adults' => 2, 'children' => []]],
        ];
    }

    private function cacheContent(int $hid, string $language, array $content): void
    {
        Cache::put("ratehawk:hotel-content:sandbox:{$language}:{$hid}", $content, now()->addHour());
    }

    // ---------------------------------------------------------------- search

    public function test_default_reader_restores_expired_search_cache_and_preserves_five_card_limit(): void
    {
        [, $token] = $this->b2bMember();
        $hids = range(101, 107);
        $this->content[101] = ['name' => 'Valid', 'latitude' => 25.0753, 'longitude' => 55.1385];
        $this->assertFalse(config('etg_content.local_reader'));
        $this->assertFalse(config('etg_content.enabled'));
        $this->cacheContent(101, 'en', ['name' => 'Expired']);
        $key = 'ratehawk:hotel-content:sandbox:en:101';
        $this->assertTrue(Cache::has($key));
        Cache::put($key, ['name' => 'Expired'], now()->subSecond());
        $this->assertFalse(Cache::has($key));
        Http::fake();
        $this->fakeSupplier($hids);

        $hotels = $this->withToken($token)->postJson('/api/v1/b2b/hotels/search', $this->searchBody())
            ->assertOk()->json('data.hotels');

        $this->assertCount(7, $hotels);
        $this->assertNull($hotels[5]['name']);
        $this->assertSame(1, $this->calls['/api/b2b/v3/search/serp/geo/'] ?? 0);
        $this->assertSame(5, $this->calls['/api/b2b/v3/hotel/info/'] ?? 0);
        $this->assertSame('Valid', $hotels[0]['name']);
        $this->assertSame('Valid', Cache::get('ratehawk:hotel-content:sandbox:en:101')['name']);
        $this->assertDatabaseHas('rt_hotels', ['name_en' => 'Valid']);
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/101/rooms', $this->roomsBody())
            ->assertOk()->assertJsonPath('hotel.latitude', 25.0753);
        $this->assertSame(5, $this->calls['/api/b2b/v3/hotel/info/']);
        Http::assertNothingSent();
    }

    public function test_search_with_content_filter_still_makes_one_content_call_per_candidate(): void
    {
        [, $token] = $this->b2bMember();
        $this->content = [
            201 => ['name' => 'Five star', 'star_rating' => 5, 'latitude' => 30.0444, 'longitude' => 31.2357],
            202 => ['name' => 'Three star', 'star_rating' => 3, 'latitude' => 30.1, 'longitude' => 31.3],
        ];
        $this->fakeSupplier([201, 202]);

        $hotels = $this->withToken($token)->postJson('/api/v1/b2b/hotels/search', $this->searchBody(['filters' => ['stars' => [5]]]))
            ->assertOk()->json('data.hotels');

        $this->assertCount(1, $hotels);
        $this->assertSame([30.0444, 31.2357], [$hotels[0]['latitude'], $hotels[0]['longitude']]);
        // Same calls as before this change: one hotel/info per candidate, nothing extra for coordinates.
        $this->assertSame(2, $this->calls['/api/b2b/v3/hotel/info/'] ?? 0);
    }

    public function test_local_reader_enriches_all_search_cards(): void
    {
        config(['etg_content.local_reader' => true]);
        [, $token] = $this->b2bMember();
        $hids = range(101, 107);
        $this->content = [
            101 => ['name' => 'Valid', 'latitude' => 25.0753, 'longitude' => 55.1385],
            102 => ['name' => 'Numeric strings', 'latitude' => '48.84324', 'longitude' => '2.3136'],
            103 => ['name' => 'Latitude out of range', 'latitude' => 95.0, 'longitude' => 55.0],
            104 => ['name' => 'Longitude out of range', 'latitude' => 25.0, 'longitude' => -181.0],
            105 => ['name' => 'No coordinates'],
            106 => ['name' => 'Beyond first five', 'latitude' => 10.0, 'longitude' => 10.0],
            107 => ['name' => 'Beyond first five', 'latitude' => 11.0, 'longitude' => 11.0],
        ];
        foreach ($this->content as $hid => $hotel) {
            $this->cacheContent($hid, 'en', $hotel);
        }
        $this->fakeSupplier($hids);

        $hotels = $this->withToken($token)->postJson('/api/v1/b2b/hotels/search', $this->searchBody())
            ->assertOk()->json('data.hotels');

        // JSON encodes 55.0 as 55; compare as float|null (never loosely, so null != 0).
        $num = fn ($v) => $v === null ? null : (float) $v;
        $coords = array_map(fn (array $h) => [$num($h['latitude']), $num($h['longitude'])], $hotels);
        $this->assertSame([
            [25.0753, 55.1385],
            [48.84324, 2.3136],
            [null, 55.0],                         // latitude out of range -> null, longitude kept
            [25.0, null],                         // longitude out of range -> null
            [null, null],                         // content without coordinates
            [10.0, 10.0],
            [11.0, 11.0],
        ], $coords);

        // All cards use locally available static content.
        $this->assertSame(1, $this->calls['/api/b2b/v3/search/serp/geo/'] ?? 0);
        $this->assertSame(0, $this->calls['/api/b2b/v3/hotel/info/'] ?? 0);
    }

    public function test_search_with_content_filter_reads_local_content(): void
    {
        config(['etg_content.local_reader' => true]);
        [, $token] = $this->b2bMember();
        $this->content = [
            201 => ['name' => 'Five star', 'star_rating' => 5, 'latitude' => 30.0444, 'longitude' => 31.2357],
            202 => ['name' => 'Three star', 'star_rating' => 3, 'latitude' => 30.1, 'longitude' => 31.3],
        ];
        foreach ($this->content as $hid => $hotel) {
            $this->cacheContent($hid, 'en', $hotel);
        }
        $this->fakeSupplier([201, 202]);

        $hotels = $this->withToken($token)->postJson('/api/v1/b2b/hotels/search', $this->searchBody(['filters' => ['stars' => [5]]]))
            ->assertOk()->json('data.hotels');

        $this->assertCount(1, $hotels);
        $this->assertSame([30.0444, 31.2357], [$hotels[0]['latitude'], $hotels[0]['longitude']]);
        $this->assertSame(0, $this->calls['/api/b2b/v3/hotel/info/'] ?? 0);
    }

    // ---------------------------------------------------------------- rooms

    public function test_search_and_rooms_use_imported_data_after_cache_eviction(): void
    {
        [, $token] = $this->b2bMember();
        $hid = 10700720;
        config(['etg_content.environment' => 'sandbox', 'etg_content.enabled' => true,
            'etg_content.key_id' => 'fake', 'etg_content.api_key' => 'fixture', 'etg_content.languages' => 'en',
            'etg_content.filters' => '{"country":[201]}', 'etg_content.interval_ms' => 1]);
        Http::preventStrayRequests();
        Http::fake([
            '*/content/v1/filter_values' => Http::response(['status' => 'ok', 'data' => [
                'country' => [['value' => '201']], 'language' => [['value' => 'en']]]]),
            '*/content/v1/hotel_ids_by_filter/' => Http::response(['status' => 'ok', 'data' => ['hids' => [$hid]]]),
            '*/content/v1/hotel_content_by_ids/' => Http::response(['status' => 'ok', 'data' => [[
                'hid' => $hid, 'name' => 'Synced Hotel', 'latitude' => 25.07, 'longitude' => 55.13]]]),
        ]);
        $this->artisan('hotels:sync-etg-content')->assertSuccessful();
        Cache::flush();
        config(['etg_content.enabled' => false, 'etg_content.local_reader' => true]);
        $this->fakeSupplier([$hid]);
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/search', $this->searchBody())
            ->assertOk()->assertJsonPath('data.hotels.0.name', 'Synced Hotel');
        $this->withToken($token)->postJson("/api/v1/b2b/hotels/$hid/rooms", $this->roomsBody(['language' => 'ar']))
            ->assertOk()->assertJsonPath('hotel.latitude', 25.07)->assertJsonPath('hotel.longitude', 55.13);
        Http::assertSentCount(3);
        $this->assertSame(['/api/b2b/v3/search/serp/geo/' => 1, '/api/b2b/v3/search/hp/' => 1], $this->calls);
    }

    public function test_rooms_response_returns_cached_coordinates_without_any_content_call(): void
    {
        [, $token] = $this->b2bMember();
        $this->cacheContent(10700720, 'en', ['name' => 'Cached', 'latitude' => 25.0753, 'longitude' => 55.1385]);
        $this->fakeSupplier([]);

        $this->withToken($token)->postJson('/api/v1/b2b/hotels/10700720/rooms', $this->roomsBody())
            ->assertOk()
            ->assertJsonPath('hotel_hid', 10700720)
            ->assertJsonPath('hotel.latitude', 25.0753)->assertJsonPath('hotel.longitude', 55.1385)->assertJsonPath('hotel.is_favorite', false);

        $this->assertSame(0, $this->calls['/api/b2b/v3/hotel/info/'] ?? 0, 'Rooms must never call hotel/info.');
        $this->assertSame(1, $this->calls['/api/b2b/v3/search/hp/'] ?? 0);
    }

    public function test_rooms_response_falls_back_to_english_cache_for_arabic(): void
    {
        [, $token] = $this->b2bMember();
        $this->cacheContent(10700721, 'en', ['latitude' => 48.87844, 'longitude' => 2.35829]);
        $this->fakeSupplier([]);

        $this->withToken($token)->postJson('/api/v1/b2b/hotels/10700721/rooms', $this->roomsBody(['language' => 'ar']))
            ->assertOk()->assertJsonPath('hotel.latitude', 48.87844)->assertJsonPath('hotel.longitude', 2.35829)->assertJsonPath('hotel.is_favorite', false);
        $this->assertSame(0, $this->calls['/api/b2b/v3/hotel/info/'] ?? 0);
    }

    public function test_rooms_response_returns_nulls_on_cache_miss_or_invalid_cached_values(): void
    {
        [, $token] = $this->b2bMember();
        $this->fakeSupplier([]);

        $this->withToken($token)->postJson('/api/v1/b2b/hotels/10700722/rooms', $this->roomsBody())
            ->assertOk()->assertJsonPath('hotel.latitude', null)->assertJsonPath('hotel.longitude', null)->assertJsonPath('hotel.is_favorite', false);

        $this->cacheContent(10700723, 'en', ['latitude' => 'north', 'longitude' => 999]);
        $this->withToken($token)->postJson('/api/v1/b2b/hotels/10700723/rooms', $this->roomsBody())
            ->assertOk()->assertJsonPath('hotel.latitude', null)->assertJsonPath('hotel.longitude', null)->assertJsonPath('hotel.is_favorite', false);

        $this->assertSame(0, $this->calls['/api/b2b/v3/hotel/info/'] ?? 0, 'A cache miss must not trigger a supplier call.');
    }

    // ------------------------------------------------------------- services

    public function test_cached_read_never_calls_the_supplier(): void
    {
        $client = \Mockery::mock(RateHawkClient::class);
        $client->shouldNotReceive('post');
        $this->app->instance(RateHawkClient::class, $client);
        $service = app(RateHawkHotelContentService::class);

        $this->assertNull($service->cached(555, 'en'));
        $this->assertNull($service->cached('not-a-hid', 'en'));
        $this->cacheContent(555, 'ar', ['name' => 'Arabic', 'latitude' => 1.0, 'longitude' => 2.0]);
        $this->assertSame('Arabic', $service->cached(555, 'ar')['name']);
        $this->assertNull($service->cached(555, 'en'), 'English is not filled from Arabic.');
        $this->cacheContent(556, 'en', ['name' => 'English']);
        $this->assertSame('English', $service->cached(556, 'ar')['name']);
        $this->assertSame('English', $service->cached(556, 'xx')['name'], 'Unknown language falls back to English.');
    }

    public function test_coordinate_range_check(): void
    {
        $this->assertSame(90.0, RateHawkPublicHotelProjector::coordinate(90, 90.0));
        $this->assertSame(-180.0, RateHawkPublicHotelProjector::coordinate('-180', 180.0));
        $this->assertSame(0.0, RateHawkPublicHotelProjector::coordinate(0, 90.0));
        foreach ([90.0001, -90.5, 'abc', '', null, true, [], NAN, INF] as $bad) {
            $this->assertNull(RateHawkPublicHotelProjector::coordinate($bad, 90.0));
        }
    }
}
