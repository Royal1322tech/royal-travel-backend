<?php

namespace Tests\Feature\Hotels;

use App\Services\Hotels\EtgContentSync;
use App\Services\Hotels\RateHawkHotelContentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class EtgContentSyncTest extends TestCase
{
    use DatabaseTransactions;

    private const PREFIX = 'https://api.ratehawk.com/api/content/v1/';
    private array $ids = [11, 12, 12, 13];
    private array $requests = [];
    private array $override = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test', DB::connection()->getDatabaseName());
        Http::preventStrayRequests();
        config(['etg_content.local_reader' => true, 'services.ratehawk.environment' => 'production', 'etg_content.environment' => 'production',
            'etg_content.enabled' => true, 'etg_content.key_id' => 'fake', 'etg_content.api_key' => 'fixture',
            'etg_content.filters' => '{"country":[201]}', 'etg_content.languages' => 'en,ar',
            'etg_content.interval_ms' => 1, 'etg_content.batch_size' => 2]);
        DB::table('rt_suppliers')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => 'RATEHAWK',
            'name' => 'RateHawk', 'status' => 'active']);
        Http::fake(function (Request $request) {
            $endpoint = substr($request->url(), strlen(self::PREFIX));
            $this->assertStringStartsWith(self::PREFIX, $request->url());
            $this->requests[] = [$endpoint, $request->data()];
            if (isset($this->override[$endpoint])) {
                return ($this->override[$endpoint])($request);
            }
            $data = match ($endpoint) {
                'filter_values' => ['language' => [['value' => 'en'], ['value' => 'ar']], 'country' => [['value' => '201']]],
                'hotel_ids_by_filter/' => ['hids' => $this->ids],
                'hotel_content_by_ids/' => array_map(fn ($hid) => $this->hotel($hid, $request['language']), $request['hids']),
            };
            $this->assertSame($endpoint === 'filter_values' ? 'GET' : 'POST', $request->method());

            return Http::response(['status' => 'ok', 'data' => $data]);
        });
    }

    private function hotel(int $hid, string $language): array
    {
        return ['hid' => $hid, 'name' => "$language $hid", 'description_struct' => [['paragraphs' => ['Description']]],
            'amenity_groups' => [['amenities' => ['wifi']]], 'room_groups' => [['name' => 'Suite']],
            'images_ext' => [['url' => 'https://example.test/{size}/1.jpg']], 'policy_struct' => [['title' => 'Meals']]];
    }

    private function sync(): string
    {
        return app(EtgContentSync::class)->run();
    }

    private function fails(string $message): void
    {
        try {
            $this->sync();
            $this->fail('Sync unexpectedly succeeded.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function test_initial_pages_resume_and_incremental_import_is_idempotent(): void
    {
        $this->travelTo(now()->startOfSecond());
        config(['etg_content.pages' => 1]);
        $this->artisan('hotels:sync-etg-content')->expectsOutputToContain('2 of 6')->assertSuccessful();
        $this->assertSame(['country' => [201]], $this->requests[1][1]);
        $this->assertNull(DB::table('rt_etg_sync_progress')->value('watermark'));
        $this->assertDatabaseCount('rt_etg_hotel_content', 2);
        $watermark = now('UTC')->subSecond()->format('Y-m-d H:i:s');
        $this->travel(2)->hours();
        $this->ids = [13]; // Recovery must still process the original snapshot.
        config(['etg_content.pages' => 5]);
        $this->sync();
        $this->assertSame('hotel_content_by_ids/', $this->requests[3][0]);
        $this->assertSame($watermark, DB::table('rt_etg_sync_progress')->value('watermark'));
        $this->assertDatabaseCount('rt_etg_hotel_content', 6);
        $reader = app(RateHawkHotelContentService::class);
        $this->assertEquals($this->hotel(11, 'ar'), $reader->getHotel(11, 'ar'));
        $this->assertEquals($this->hotel(11, 'en'), $reader->getHotel(11));
        $this->assertDatabaseHas('rt_hotels', ['name_en' => 'en 11', 'name_ar' => 'ar 11']);

        $this->requests = [];
        $this->override['hotel_content_by_ids/'] = fn ($r) => Http::response(['status' => 'ok',
            'data' => [['hid' => 13, 'name' => 'Updated '.$r['language']]]]);
        $this->sync();
        $this->assertSame(['country' => [201], 'updated_since' => $watermark], $this->requests[1][1]);
        $this->sync();
        $this->assertDatabaseCount('rt_etg_hotel_content', 6);
        $this->assertDatabaseCount('rt_supplier_hotels', 3);
        $this->assertSame('Updated en', $reader->getHotel(13)['name']);
        $this->assertSame([['name' => 'Suite']], $reader->getHotel(13)['room_groups']);
        config(['services.ratehawk.environment' => 'sandbox']);
        $this->assertNull($reader->cached(13));
    }

    public function test_failed_persistence_rolls_back_whole_batch_and_resumes(): void
    {
        config(['etg_content.languages' => 'en', 'etg_content.pages' => 1]);
        $this->ids = [11, 12, 13, 14];
        $this->sync();
        $checkpoint = DB::table('rt_etg_sync_progress')->first();
        $this->override['hotel_content_by_ids/'] = fn () => Http::response(['status' => 'ok',
            'data' => [$this->hotel(13, 'en'), ['hid' => 14]]]);
        $this->fails('Missing hotel name');
        $this->assertEquals($checkpoint, DB::table('rt_etg_sync_progress')->first());
        $this->assertDatabaseCount('rt_etg_hotel_content', 2);
        $this->assertDatabaseMissing('rt_supplier_hotels', ['external_hotel_id' => '13']);
        unset($this->override['hotel_content_by_ids/']);
        $this->sync();
        $this->assertDatabaseCount('rt_etg_hotel_content', 4);
        $this->assertNull(DB::table('rt_etg_sync_progress')->value('hids'));

        $this->override['hotel_content_by_ids/'] = fn () => Http::response(['status' => 'ok', 'data' => []]);
        $checkpoint = DB::table('rt_etg_sync_progress')->first();
        $this->sync();
        $this->assertNotEquals($checkpoint, DB::table('rt_etg_sync_progress')->first());
        $this->assertEquals($this->hotel(13, 'en'), app(RateHawkHotelContentService::class)->getHotel(13));
    }

    public function test_missing_content_advances_checkpoint_without_deleting_existing_hotel(): void
    {
        config(['etg_content.languages' => 'en', 'etg_content.pages' => 1]);
        $this->ids = [11, 12];
        $this->sync();
        $this->override['hotel_content_by_ids/'] = fn () => Http::response(['status' => 'ok', 'data' => []]);
        $this->sync();
        $this->assertDatabaseCount('rt_etg_hotel_content', 2);
        $this->assertDatabaseHas('rt_hotels', ['name_en' => 'en 12']);
        $this->assertNull(DB::table('rt_etg_sync_progress')->value('hids'));
    }

    public function test_rate_limits_and_transient_errors_retry_with_a_bounded_budget(): void
    {
        $this->ids = [];
        $attempts = 0;
        $times = [];
        $this->override['hotel_ids_by_filter/'] = function () use (&$attempts, &$times) {
            $times[] = hrtime(true);
            return match (++$attempts) {
                1 => Http::response([], 429, ['Retry-After' => '1']),
                2 => Http::response([], 503),
                default => Http::response(['status' => 'ok', 'data' => ['hids' => []]]),
            };
        };
        $this->sync();
        $this->assertSame(3, $attempts);
        $this->assertGreaterThanOrEqual(990000000, $times[1] - $times[0]);
        $this->assertGreaterThanOrEqual(1990000000, $times[2] - $times[1]);
        $saved = DB::table('rt_etg_sync_progress')->first();
        config(['etg_content.retries' => 0]);
        $this->override['hotel_ids_by_filter/'] = fn () => Http::response([], 429,
            ['X-RateLimit-Reset' => gmdate('Y-m-d\TH:i:s', time() + 180)]);
        $this->fails('retry budget exhausted');
        $count = count($this->requests);
        $this->fails('later run');
        $this->assertCount($count, $this->requests);
        $this->assertEquals($saved, DB::table('rt_etg_sync_progress')->first());
    }

    public function test_concurrent_command_cannot_start_discovery(): void
    {
        config(['database.connections.etg_competitor' => config('database.connections.pgsql')]);
        $other = DB::connection('etg_competitor');
        $other->select("SELECT pg_advisory_lock(hashtext('rt_etg_content_sync'))");
        try {
            $this->fails('is running');
            Http::assertNothingSent();
        } finally {
            DB::purge('etg_competitor');
        }
    }

    public function test_scope_languages_and_size_limits_fail_closed(): void
    {
        config(['etg_content.enabled' => false]);
        $this->artisan('hotels:sync-etg-content')->expectsOutputToContain('disabled')->assertSuccessful();
        config(['etg_content.enabled' => true, 'etg_content.filters' => '{}']);
        $this->fails('explicit ETG filter scope');
        Http::assertNothingSent();
        config(['etg_content.filters' => '{"country":[999]}']);
        $this->fails('did not advertise');
        config(['etg_content.filters' => '{"country":[201]}', 'etg_content.max_ids' => 2]);
        $this->fails('oversized HID list');
        config(['services.ratehawk.environment' => 'sandbox', 'etg_content.environment' => 'sandbox']);
        $this->fails('supported catalogue languages');
        $this->assertDatabaseCount('rt_etg_sync_progress', 0);
    }
}
