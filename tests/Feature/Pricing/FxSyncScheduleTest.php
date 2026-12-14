<?php

namespace Tests\Feature\Pricing;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class FxSyncScheduleTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.open_exchange_rates.app_id', 'fake-test-key');
        config()->set('services.open_exchange_rates.url', 'https://openexchangerates.org/api/latest.json');
        config()->set('services.open_exchange_rates.timeout', 10);

        Http::preventStrayRequests();
    }

    private function fxSyncEvent(): Event
    {
        $events = array_values(array_filter(
            app(Schedule::class)->events(),
            fn (Event $event) => str_contains((string) $event->command, 'royal:fx-sync')
        ));

        $this->assertCount(1, $events, 'royal:fx-sync must be scheduled exactly once.');

        return $events[0];
    }

    /** @return array<int, array<string, mixed>> */
    private function seedExistingRates(): array
    {
        DB::table('rt_fx_rates')->insert([
            'base_currency' => 'USD',
            'quote_currency' => 'EGP',
            'rate_type' => 'reference',
            'rate' => '50.000000000000',
            'source' => 'open_exchange_rates',
            'effective_at' => now()->subHours(2),
            'expires_at' => now()->addHours(22),
            'recorded_at' => now()->subHours(2),
        ]);

        return $this->ratesSnapshot();
    }

    /** @return array<int, array<string, mixed>> */
    private function ratesSnapshot(): array
    {
        return DB::table('rt_fx_rates')->orderBy('id')->get()
            ->map(fn ($row) => (array) $row)->all();
    }

    public function test_schedule_runs_fx_sync_every_six_hours_without_overlap_in_background(): void
    {
        $event = $this->fxSyncEvent();

        $this->assertSame('0 */6 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->runInBackground);
    }

    public function test_scheduled_fx_sync_is_skipped_with_a_log_line_when_app_id_is_missing(): void
    {
        $event = $this->fxSyncEvent();

        Log::spy();
        config()->set('services.open_exchange_rates.app_id', null);
        $this->assertFalse($event->filtersPass($this->app));
        Log::shouldHaveReceived('info')->once()
            ->with('royal:fx-sync skipped: Open Exchange Rates app id is not configured.');

        config()->set('services.open_exchange_rates.app_id', '   ');
        $this->assertFalse($event->filtersPass($this->app));

        config()->set('services.open_exchange_rates.app_id', 'fake-test-key');
        $this->assertTrue($event->filtersPass($this->app));

        Http::assertNothingSent();
    }

    public function test_successful_sync_saves_reference_rates(): void
    {
        $timestamp = now()->subMinutes(30)->getTimestamp();
        Http::fake([
            'openexchangerates.org/*' => Http::response([
                'base' => 'USD',
                'timestamp' => $timestamp,
                'rates' => ['EGP' => 54.2997, 'SAR' => 3.766087],
            ], 200),
        ]);

        $this->artisan('royal:fx-sync')
            ->expectsOutput('Saved 2 reference rate(s).')
            ->assertExitCode(0);

        Http::assertSentCount(1);
        $saved = DB::table('rt_fx_rates')
            ->where('source', 'open_exchange_rates')
            ->where('effective_at', gmdate('Y-m-d H:i:s', $timestamp) . '+00')
            ->pluck('rate', 'quote_currency');
        $this->assertSame(0, bccomp((string) $saved['EGP'], '54.2997', 12));
        $this->assertSame(0, bccomp((string) $saved['SAR'], '3.766087', 12));
    }

    public function test_rate_limited_sync_fails_once_and_keeps_existing_rates(): void
    {
        $before = $this->seedExistingRates();
        Http::fake([
            'openexchangerates.org/*' => Http::response(['error' => true, 'status' => 429], 429),
        ]);

        $this->artisan('royal:fx-sync')
            ->expectsOutput('FX synchronization failed. Check credentials, currencies and provider response.')
            ->assertExitCode(1);

        Http::assertSentCount(1);
        $this->assertSame($before, $this->ratesSnapshot());
    }

    public function test_timed_out_sync_fails_once_and_keeps_existing_rates(): void
    {
        $before = $this->seedExistingRates();
        Http::fake([
            'openexchangerates.org/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
        ]);

        $this->artisan('royal:fx-sync')
            ->expectsOutput('FX synchronization failed. Check credentials, currencies and provider response.')
            ->assertExitCode(1);

        $this->assertSame($before, $this->ratesSnapshot());
    }

    public function test_server_error_sync_fails_and_keeps_existing_rates(): void
    {
        $before = $this->seedExistingRates();
        Http::fake(['openexchangerates.org/*' => Http::response('', 503)]);

        $this->artisan('royal:fx-sync')->assertExitCode(1);

        Http::assertSentCount(1);
        $this->assertSame($before, $this->ratesSnapshot());
    }

    public function test_manual_sync_without_app_id_fails_without_calling_provider_or_touching_rates(): void
    {
        $before = $this->seedExistingRates();
        config()->set('services.open_exchange_rates.app_id', null);

        $this->artisan('royal:fx-sync')->assertExitCode(1);

        Http::assertNothingSent();
        $this->assertSame($before, $this->ratesSnapshot());
    }
}
