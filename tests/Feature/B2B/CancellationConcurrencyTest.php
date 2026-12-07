<?php

namespace Tests\Feature\B2B;

use App\Services\Bookings\BookingCancellationService;
use App\Services\Bookings\CancellationActivity;
use App\Services\Loyalty\B2BLoyaltyService;
use App\Services\Suppliers\RateHawk\RateHawkClient;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;
use Throwable;

/** Uses committed synthetic fixtures in a disposable database so separate workers can race. */
final class CancellationConcurrencyTest extends TestCase
{
    use B2BBookingApiFixtures;

    public function test_two_workers_dispatch_settle_reverse_loyalty_and_notify_once(): void
    {
        if (!function_exists('pcntl_fork') || !filter_var(env('ROYAL_CANCEL_RACE_TEST'), FILTER_VALIDATE_BOOLEAN)
            || DB::connection()->getDatabaseName() !== 'royal_cancel_race_test') {
            $this->markTestSkipped('Requires pcntl and an explicitly enabled disposable royal_cancel_race_test database.');
        }

        $this->setUpB2BFixtures();
        $this->travelTo(CarbonImmutable::parse('2026-12-06T12:00:00Z'));
        config(['mail.default' => 'array', 'mail.from.address' => 'qa@example.test', 'booking_mail.royal_inbox' => 'accounting@example.test']);
        DB::table('rt_loyalty_rules')->whereNull('company_id')->where('currency', 'USD')
            ->update(['effective_from' => now()->subDay()]);
        $company = $this->company();
        [$actor, $token] = $this->member($company, 'company_admin');
        $booking = $this->createDraft($actor, $token, $company);
        $ok = ['status' => 'ok', 'error' => null, 'data' => null];
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [$ok], 'status' => [$ok]], random_int(10000000, 99999999));
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])
            ->assertOk()->assertJsonPath('status', 'confirmed');
        $this->app->forgetInstance(RateHawkClient::class);

        $award = DB::table('rt_loyalty_booking_awards')->where('booking_id', $booking)->firstOrFail();
        $initialPoints = (int) $award->points;
        $this->assertGreaterThan(0, $initialPoints);
        $this->assertSame('available', $award->state);
        $this->assertDatabaseHas('rt_loyalty_entries', ['dedupe_key' => "earn:$booking", 'points' => $initialPoints]);
        $this->assertSame($initialPoints, app(B2BLoyaltyService::class)->balances($company)['available']);

        $dir = sys_get_temp_dir() . '/royal-cancel-race-' . Str::random(12);
        mkdir($dir, 0700);
        try {
            $deadline = now()->addHours(50)->toIso8601String();
            Http::preventStrayRequests();
            Http::fake([
                '*/hotel/order/info/' => function ($request) use ($deadline) {
                    return Http::response(['status' => 'ok', 'data' => ['orders' => [[
                        'partner_data' => ['order_id' => $request['search']['partner_order_ids'][0]],
                        'cancellation_info' => ['free_cancellation_before' => $deadline],
                    ]]]]);
                },
                '*/hotel/order/cancel/' => function () use ($dir) {
                    file_put_contents("$dir/supplier", "cancel\n", FILE_APPEND | LOCK_EX);
                    return Http::response(['status' => 'processing']);
                },
            ]);
            $service = app(BookingCancellationService::class);
            $preview = $service->refreshPreview($booking);
            $input = ['reason' => 'Synthetic race fixture', 'preview_token' => $preview['preview_token'], 'accept_cancellation_terms' => true];
            $ids = $this->race($dir, 'submit', 'rt_bookings', $booking,
                fn () => app(BookingCancellationService::class)->submit($booking, $actor->id, 'website', $input)['id']);
            $id = $ids[0];
            $this->assertSame([$id, $id], $ids);
            $this->assertSame(["cancel"], file("$dir/supplier", FILE_IGNORE_NEW_LINES));
            $this->assertSame(1, DB::table('rt_cancellation_requests')->where('booking_id', $booking)->count());
            $this->assertSame($initialPoints, app(B2BLoyaltyService::class)->balances($company)['available']);

            $response = [
                'status' => 'cancelled',
                'amount_payable' => ['amount' => '0.00', 'currency_code' => 'USD'],
                'amount_refunded' => ['amount' => '42.00', 'currency_code' => 'USD'],
            ];
            $this->race($dir, 'confirm', 'rt_bookings', $booking,
                fn () => app(BookingCancellationService::class)->confirm($id, $response));
            $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $id, 'refund_status' => 'full_approved']);
            $this->assertDatabaseMissing('rt_b2b_finance_entries', ['reference' => "booking:$booking:wallet:refund"]);
            $this->assertDatabaseHas('rt_bookings', ['id' => $booking, 'status' => 'cancelled']);
            $this->assertDatabaseHas('rt_loyalty_booking_awards', ['booking_id' => $booking, 'state' => 'void']);
            $this->assertDatabaseHas('rt_loyalty_entries', ['dedupe_key' => "void:$booking", 'points' => -$initialPoints, 'balance_bucket' => 'available']);
            $this->assertSame(1, DB::table('rt_loyalty_entries')->where('dedupe_key', "void:$booking")->count());
            $this->assertSame(['pending' => 0, 'available' => 0], app(B2BLoyaltyService::class)->balances($company));

            // 2026-12-07: a verified free cancellation is approved automatically for the full capture.
            $this->assertNotNull(DB::table('rt_cancellation_requests')->where('id', $id)->value('refund_approved_at'));
            $this->race($dir, 'settle', 'rt_cancellation_requests', $id,
                fn () => app(BookingCancellationService::class)->settle($id));
            $service->reconcile(DB::table('rt_cancellation_requests')->where('id', $id)->firstOrFail());
            $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $id, 'refund_status' => 'completed', 'settled_refund_cents' => 5500]);
            $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$booking:wallet:refund")->count());
            $this->assertSame(50000, (int) $this->wallet($company)->wallet_cents);
            $this->assertSame(1, DB::table('rt_loyalty_entries')->where('dedupe_key', "void:$booking")->count());

            // The single customer outcome email, queued after the wallet credit.
            $this->assertSame(1, DB::table('rt_cancellation_events')->where('request_id', $id)->where('event', 'customer_outcome')->count());
            $event = DB::table('rt_cancellation_events')->where('request_id', $id)->where('event', 'customer_outcome')->value('id');
            $this->travel(2)->minutes();
            Event::listen(MessageSent::class, function (MessageSent $event) use ($dir): void {
                file_put_contents("$dir/mail", $event->message->getSubject() . "\n", FILE_APPEND | LOCK_EX);
            });
            $this->race($dir, 'notify', 'rt_cancellation_events', $event,
                fn () => app(CancellationActivity::class)->deliverPending(1));
            $this->assertDatabaseHas('rt_cancellation_events', ['id' => $event, 'mail_state' => 'sent']);
            $subjects = file("$dir/mail", FILE_IGNORE_NEW_LINES);
            $this->assertCount(1, $subjects);
            $this->assertStringContainsString('Royal Vacation | Booking cancelled |', $subjects[0]);
        } finally {
            foreach (glob("$dir/*") as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    /** Hold the contested production row until PostgreSQL reports both child sessions blocked on locks. */
    private function race(string $dir, string $phase, string $table, string|int $key, callable $work): array
    {
        DB::disconnect();
        $pids = [];
        for ($i = 0; $i < 2; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    $until = microtime(true) + 10;
                    while (!is_file("$dir/$phase.go") && microtime(true) < $until) {
                        usleep(10000);
                    }
                    if (!is_file("$dir/$phase.go")) {
                        throw new \RuntimeException('Worker barrier timeout.');
                    }
                    DB::select("select set_config('application_name', ?, false)", ["royal_race_$phase-$i"]);
                    $result = $work();
                    file_put_contents("$dir/$phase.$i", json_encode(['result' => $result], JSON_THROW_ON_ERROR));
                    exit(0);
                } catch (Throwable $error) {
                    file_put_contents("$dir/$phase.$i", json_encode(['error' => $error->getMessage()], JSON_THROW_ON_ERROR));
                    exit(1);
                }
            }
            $this->assertGreaterThan(0, $pid);
            $pids[] = $pid;
        }

        DB::beginTransaction();
        try {
            DB::table($table)->where('id', $key)->lockForUpdate()->firstOrFail();
            touch("$dir/$phase.go");
            $until = microtime(true) + 8;
            do {
                DB::select('select pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->whereIn('application_name', ["royal_race_$phase-0", "royal_race_$phase-1"])
                    ->where('wait_event_type', 'Lock')->count();
                if ($waiting === 2) {
                    break;
                }
                usleep(20000);
            } while (microtime(true) < $until);
        } finally {
            DB::commit();
        }

        $results = [];
        foreach ($pids as $i => $pid) {
            pcntl_waitpid($pid, $status);
            $result = json_decode(file_get_contents("$dir/$phase.$i"), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(0, pcntl_wexitstatus($status), $result['error'] ?? '');
            $results[] = $result['result'];
        }
        $this->assertSame(2, $waiting, "Both $phase workers must contend on PostgreSQL locks.");

        return $results;
    }
}
