<?php

declare(strict_types=1);

namespace Tests\Feature\Hotels;

use App\Services\Hotels\HotelCatalogService;
use App\Services\Suppliers\RateHawk\RateHawkClient;
use App\Support\Sleeper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * hotels:warm-area: one serp/geo, throttled hotel/info one at a time, stop at the first 429,
 * skip known hids, idempotent. A recording fake RateHawkClient counts every call; a fake Sleeper
 * records the pauses instead of waiting.
 */
final class WarmHotelAreaTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> supplier paths in call order */
    public array $calls = [];

    /** @var list<array> serp/geo payloads */
    public array $geoPayloads = [];

    /** @var list<float> recorded pauses */
    public array $sleeps = [];

    /** hotel/info call number (1-based) that answers HTTP 429, or null */
    public ?int $rateLimitAt = null;

    /** @var list<int> hids that answer a non-429 error */
    public array $failingHids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test', DB::connection()->getDatabaseName(), 'Isolated test DB required.');
        Cache::flush();
        config(['services.ratehawk.environment' => 'sandbox']);
        DB::table('rt_supplier_hotels')->delete();
        DB::table('rt_hotels')->whereNotIn('id', DB::table('rt_hotel_booking_details')->whereNotNull('hotel_id')->select('hotel_id'))->delete();
        if (!DB::table('rt_suppliers')->where('code', 'RATEHAWK')->exists()) {
            DB::table('rt_suppliers')->insert(['id' => (string) Str::uuid(), 'code' => 'RATEHAWK', 'name' => 'RateHawk', 'status' => 'active', 'adapter_code' => 'RATEHAWK']);
        }
        $test = $this;
        $this->app->instance(Sleeper::class, new class ($test) extends Sleeper {
            public function __construct(private readonly object $test) {}

            public function sleep(float $seconds): void
            {
                $this->test->sleeps[] = $seconds;
            }
        });
    }

    private function fakeSupplier(array $hids): void
    {
        $test = $this;
        $this->app->instance(RateHawkClient::class, new class ($test, $hids) extends RateHawkClient {
            private int $infoCalls = 0;

            public function __construct(private readonly object $test, private readonly array $hids) {}

            public function post(string $path, array $payload, int $timeout = 30): array
            {
                $this->test->calls[] = $path;
                if ($path === '/api/b2b/v3/search/serp/geo/') {
                    $this->test->geoPayloads[] = $payload;

                    return ['status' => 'ok', 'data' => ['hotels' => array_map(fn (int $hid) => ['id' => "h{$hid}", 'hid' => $hid, 'rates' => []], $this->hids)]];
                }
                if ($path === '/api/b2b/v3/hotel/info/') {
                    $this->infoCalls++;
                    if ($this->test->rateLimitAt !== null && $this->infoCalls >= $this->test->rateLimitAt) {
                        throw new RuntimeException('RateHawk API returned HTTP 429');
                    }
                    $hid = (int) $payload['hid'];
                    if (in_array($hid, $this->test->failingHids, true)) {
                        throw new RuntimeException('RateHawk API returned HTTP 500');
                    }

                    return ['status' => 'ok', 'data' => [
                        'id' => "h{$hid}", 'hid' => $hid, 'name' => "Warm Hotel {$hid}", 'address' => "{$hid} Street",
                        'latitude' => 25.19 + $hid / 1_000_000, 'longitude' => 55.27, 'star_rating' => 4,
                        'region' => ['name' => 'Dubai', 'country_code' => 'AE'],
                    ]];
                }

                throw new \LogicException("Unexpected supplier call {$path}");
            }
        });
    }

    private function callsTo(string $path): int
    {
        return count(array_filter($this->calls, fn (string $call) => $call === $path));
    }

    private function args(array $extra = []): array
    {
        return array_merge(['area' => 'downtown-dubai', '--checkin' => now()->addDays(30)->toDateString(), '--checkout' => now()->addDays(33)->toDateString()], $extra);
    }

    private function saved(): array
    {
        return DB::table('rt_supplier_hotels')->orderBy('external_hotel_id')->pluck('external_hotel_id')->map(fn ($hid) => (int) $hid)->all();
    }

    public function test_one_serp_geo_then_hotel_info_one_at_a_time_with_the_throttle(): void
    {
        $this->fakeSupplier([501, 502, 503]);

        $this->artisan('hotels:warm-area', $this->args(['--sleep' => 3]))
            ->expectsOutputToContain('serp/geo returned 3 hotels; 0 already in the catalogue; 3 to fetch')
            ->expectsOutputToContain('Saved 3 hotels (0 from cache, 3 hotel/info calls); 0 without coordinates; 0 failed; 0 left.')
            ->assertSuccessful();

        $this->assertSame(1, $this->callsTo('/api/b2b/v3/search/serp/geo/'));
        $this->assertSame(3, $this->callsTo('/api/b2b/v3/hotel/info/'));
        $this->assertSame('/api/b2b/v3/search/serp/geo/', $this->calls[0], 'serp/geo comes first');
        $this->assertSame([3.0, 3.0], $this->sleeps, 'a pause between calls, none before the first');
        $this->assertSame(25.1972, $this->geoPayloads[0]['latitude']);
        $this->assertSame(3000, $this->geoPayloads[0]['radius']);
        $this->assertSame([501, 502, 503], $this->saved());
        $this->assertCount(3, app(HotelCatalogService::class)->locate([501, 502, 503]));
    }

    public function test_stops_at_the_first_429_and_resumes_later_skipping_saved_hotels(): void
    {
        $this->fakeSupplier([601, 602, 603, 604]);
        $this->rateLimitAt = 3;

        $this->artisan('hotels:warm-area', $this->args())
            ->expectsOutputToContain('Stopped at the first HTTP 429 from RateHawk. 2 hotels left')
            ->assertFailed();
        $this->assertSame(3, $this->callsTo('/api/b2b/v3/hotel/info/'), 'no call after the 429');
        $this->assertSame([601, 602], $this->saved());

        // Resume: the two saved hotels are skipped; only the remaining two are fetched.
        $this->calls = [];
        $this->sleeps = [];
        $this->rateLimitAt = null;
        $this->fakeSupplier([601, 602, 603, 604]);
        $this->artisan('hotels:warm-area', $this->args())
            ->expectsOutputToContain('2 already in the catalogue; 2 to fetch')
            ->expectsOutputToContain('Saved 2 hotels (0 from cache, 2 hotel/info calls)')
            ->assertSuccessful();
        $this->assertSame(2, $this->callsTo('/api/b2b/v3/hotel/info/'));
        $this->assertSame([601, 602, 603, 604], $this->saved());
    }

    public function test_is_idempotent_a_second_run_makes_no_hotel_info_call(): void
    {
        $this->fakeSupplier([701, 702]);
        $this->artisan('hotels:warm-area', $this->args())->assertSuccessful();
        $this->calls = [];
        $this->sleeps = [];

        $this->artisan('hotels:warm-area', $this->args())
            ->expectsOutputToContain('2 already in the catalogue; 0 to fetch')
            ->assertSuccessful();
        $this->assertSame(['/api/b2b/v3/search/serp/geo/'], $this->calls);
        $this->assertSame([], $this->sleeps);
        $this->assertSame(2, DB::table('rt_supplier_hotels')->count());
        $this->assertSame(2, DB::table('rt_hotels')->count());
    }

    public function test_cached_content_is_saved_without_a_call_and_the_limit_caps_calls(): void
    {
        Cache::put('ratehawk:hotel-content:sandbox:en:801', ['id' => 'h801', 'name' => 'Cached Warm', 'latitude' => 25.2, 'longitude' => 55.28], 3600);
        $this->fakeSupplier([801, 802, 803, 804]);

        $this->artisan('hotels:warm-area', $this->args(['--limit' => 2]))
            ->expectsOutputToContain('Saved 3 hotels (1 from cache, 2 hotel/info calls)')
            ->expectsOutputToContain('Reached --limit=2. 1 hotels left')
            ->assertSuccessful();
        $this->assertSame(2, $this->callsTo('/api/b2b/v3/hotel/info/'));
        $this->assertSame([801, 802, 803], $this->saved());
    }

    public function test_the_hard_cap_is_100_calls(): void
    {
        $this->fakeSupplier(range(10001, 10105));

        $this->artisan('hotels:warm-area', $this->args(['--limit' => 500]))
            ->expectsOutputToContain('Reached --limit=100. 5 hotels left')
            ->assertSuccessful();
        $this->assertSame(100, $this->callsTo('/api/b2b/v3/hotel/info/'));
        $this->assertCount(99, $this->sleeps);
    }

    public function test_dry_run_makes_only_the_serp_geo_call_and_writes_nothing(): void
    {
        $this->fakeSupplier([901, 902]);
        $this->artisan('hotels:warm-area', $this->args(['--dry-run' => true]))
            ->expectsOutputToContain('2 to fetch')->expectsOutputToContain('Dry run')->assertSuccessful();
        $this->assertSame(['/api/b2b/v3/search/serp/geo/'], $this->calls);
        $this->assertSame([], $this->saved());
    }

    public function test_stops_after_three_consecutive_non_429_failures(): void
    {
        $this->fakeSupplier([951, 952, 953, 954]);
        $this->failingHids = [951, 952, 953];
        $this->artisan('hotels:warm-area', $this->args())
            ->expectsOutputToContain('Stopped after 3 consecutive failures. 1 hotels left')->assertFailed();
        $this->assertSame(3, $this->callsTo('/api/b2b/v3/hotel/info/'));
    }

    public function test_refuses_bad_input_production_and_non_sandbox_areas_without_any_call(): void
    {
        $this->fakeSupplier([1]);
        $this->artisan('hotels:warm-area', $this->args(['area' => 'nasr-city']))->expectsOutputToContain('Unknown or unavailable area')->assertFailed();
        $this->artisan('hotels:warm-area', $this->args(['area' => 'dubai-marina']))->assertFailed();
        $this->artisan('hotels:warm-area', $this->args(['--checkin' => '2020-01-01']))->assertFailed();
        $this->artisan('hotels:warm-area', ['area' => 'downtown-dubai'])->assertFailed();
        $this->artisan('hotels:warm-area', $this->args(['--sleep' => 0]))->assertFailed();
        config(['services.ratehawk.environment' => 'production']);
        $this->artisan('hotels:warm-area', $this->args())->expectsOutputToContain('sandbox (staging) only')->assertFailed();
        $this->assertSame([], $this->calls);
    }

    public function test_is_not_exposed_as_a_web_route(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            $this->assertStringNotContainsString('warm', $route->uri());
        }
    }
}
