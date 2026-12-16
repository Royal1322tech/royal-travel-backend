<?php

namespace Tests\Feature\B2B;

use App\Services\Bookings\BookingCancellationService;
use App\Services\Bookings\Deferred\DeferredPaymentExpiry;
use App\Services\Bookings\Deferred\DeferredPaymentOutbox;
use App\Services\Bookings\Deferred\DeferredPayments;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\B2BBookingApiFixtures;
use Tests\Support\DeferredPaymentFixtures;
use Tests\TestCase;

/** Separate PostgreSQL connections contending on committed rows; disposable database only. */
final class DeferredPaymentConcurrencyTest extends TestCase
{
    use B2BBookingApiFixtures, DeferredPaymentFixtures;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('pcntl_fork') || ! filter_var(env('ROYAL_DEFERRED_RACE_TEST'), FILTER_VALIDATE_BOOLEAN)
            || DB::connection()->getDatabaseName() !== 'royal_deferred_race_test') {
            $this->markTestSkipped('Requires pcntl and an explicitly enabled disposable royal_deferred_race_test database.');
        }
        $this->setUpDeferred();
        $this->dir = sys_get_temp_dir().'/deferred-race-'.bin2hex(random_bytes(6));
        mkdir($this->dir, 0700);
        $dir = $this->dir;
        Event::listen(MessageSent::class, fn (MessageSent $e) => file_put_contents("$dir/mail", $e->message->getSubject()."\n", FILE_APPEND | LOCK_EX));
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            array_map('unlink', glob($this->dir.'/*'));
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    /** Both workers must be blocked on the same booking row before it is released. @return list<array> */
    private function race(string $booking, callable $work): array
    {
        array_map('unlink', glob($this->dir.'/r*'));
        DB::disconnect();
        $pids = [];
        for ($i = 0; $i < 2; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    $until = microtime(true) + 10;
                    while (! is_file($this->dir.'/rgo') && microtime(true) < $until) {
                        usleep(5000);
                    }
                    DB::select("select set_config('application_name', ?, false)", ['deferred_race_'.$i]);
                    try {
                        $result = $work($i);
                    } catch (HttpException $e) {
                        $result = 'http '.$e->getStatusCode();
                    }
                    file_put_contents($this->dir.'/r'.$i, json_encode(['result' => $result]));
                } catch (\Throwable $e) {
                    file_put_contents($this->dir.'/r'.$i, json_encode(['error' => get_class($e).': '.$e->getMessage()]));
                }
                // Skip PHPUnit shutdown in the child.
                posix_kill(getmypid(), SIGKILL);
            }
            $pids[] = $pid;
        }
        DB::beginTransaction();
        DB::table('rt_bookings')->where('id', $booking)->lockForUpdate()->firstOrFail();
        touch($this->dir.'/rgo');
        $until = microtime(true) + 10;
        do {
            usleep(20000);
            DB::select('select pg_stat_clear_snapshot()');
            $waiting = DB::table('pg_stat_activity')->where('application_name', 'like', 'deferred_race_%')->where('wait_event_type', 'Lock')->count();
        } while ($waiting < 2 && microtime(true) < $until);
        DB::commit();
        $results = [];
        foreach ($pids as $i => $pid) {
            pcntl_waitpid($pid, $status);
            $value = json_decode((string) file_get_contents($this->dir.'/r'.$i), true);
            $this->assertArrayNotHasKey('error', $value, $value['error'] ?? '');
            $results[] = $value['result'];
        }
        $this->assertSame(2, $waiting, 'Both workers must actually contend on PostgreSQL locks.');

        return $results;
    }

    private function consistent(string $booking, string $company): string
    {
        $row = $this->deferred($booking);
        $captures = DB::table('rt_b2b_finance_entries')->where('reference', "booking:$booking:wallet:capture")->count();
        $this->assertSame($row->state === 'paid' ? 1 : 0, $captures);
        $this->assertSame($captures, DB::table('rt_financial_reservations')->where('booking_id', $booking)->count());
        $this->assertSame(50000 - $captures * 5500, (int) $this->wallet($company)->wallet_cents);
        $this->assertSame(0, (int) $this->wallet($company)->wallet_reserved_cents);
        $this->assertSame($captures, DB::table('rt_loyalty_entries')->where('dedupe_key', "earn:$booking")->count());
        $this->assertSame($captures, DB::table('rt_b2b_invoice_mail_deliveries')->where('booking_id', $booking)->count());

        return $row->state;
    }

    public function test_two_payments_debit_once(): void
    {
        [$booking, $company, $user] = $this->confirmedUnpaid();
        $results = $this->race($booking, fn () => app(DeferredPayments::class)->pay($booking, $user->id));
        $replayed = array_column($results, 'replayed');
        sort($replayed);
        $this->assertSame([false, true], $replayed);
        $this->assertSame($results[0]['payment']['paid_at'], $results[1]['payment']['paid_at']);
        $this->assertSame('paid', $this->consistent($booking, $company));
        $this->assertSame('sent', DB::table('rt_b2b_invoice_mail_deliveries')->where('booking_id', $booking)->value('state'));
    }

    public function test_payment_races_customer_cancellation(): void
    {
        $states = [];
        for ($round = 0; $round < 4; $round++) {
            [$booking, $company, $user, , $cutoff] = $this->confirmedUnpaid();
            $dir = $this->dir;
            $this->supplier(['info' => $this->info($cutoff), 'cancel' => function () use ($dir) {
                file_put_contents("$dir/cancel", "x\n", FILE_APPEND | LOCK_EX);

                return ['status' => 'processing'];
            }]);
            @unlink("$dir/cancel");
            $token = app(BookingCancellationService::class)->refreshPreview($booking)['preview_token'];
            $results = $this->race($booking, function (int $i) use ($booking, $user, $token, $round) {
                // PostgreSQL grants the row in queue order: alternate which worker queues first.
                usleep($i === $round % 2 ? 0 : 700000);
                if ($i === 0) {
                    return app(DeferredPayments::class)->pay($booking, $user->id)['payment']['status'];
                }
                app(BookingCancellationService::class)->submit($booking, $user->id, 'website',
                    ['reason' => 'Race', 'preview_token' => $token, 'accept_cancellation_terms' => true]);

                return 'cancelling';
            });
            $state = $this->consistent($booking, $company);
            $requests = DB::table('rt_cancellation_requests')->where('booking_id', $booking)->count();
            if ($state === 'paid') {
                // The accepted terms said "nothing paid": after a payment they must be previewed again.
                $this->assertSame(['paid', 'http 409'], $results);
                $this->assertSame(0, $requests);
                $this->assertFileDoesNotExist("$dir/cancel");
            } else {
                $this->assertSame(['http 409', 'cancelling'], $results);
                $this->assertSame(1, $requests);
                $this->assertCount(1, file("$dir/cancel"));
            }
            $states[] = $state;
        }
        $this->assertSame(['paid', 'void', 'paid', 'void'], $states);
    }

    public function test_two_expiry_workers_and_late_payment_create_one_cancellation(): void
    {
        [$booking, $company, $user, , $cutoff] = $this->confirmedUnpaid();
        $dir = $this->dir;
        $this->supplier(['info' => $this->info($cutoff), 'cancel' => function () use ($dir) {
            file_put_contents("$dir/cancel", "x\n", FILE_APPEND | LOCK_EX);

            return $this->cancelled();
        }]);
        $this->passDeadline($booking);
        $results = $this->race($booking, fn (int $i) => $i === 0 ? app(DeferredPaymentExpiry::class)->expire($booking)
            : app(DeferredPayments::class)->pay($booking, $user->id));
        $this->assertSame([true, 'http 409'], $results);
        $this->race($booking, fn () => app(BookingCancellationService::class)->dispatchUnpaid(
            DB::table('rt_cancellation_requests')->where('booking_id', $booking)->value('id')));
        $this->assertCount(1, file("$dir/cancel"));
        $this->assertSame('expired', $this->consistent($booking, $company));
        $this->assertSame(1, DB::table('rt_cancellation_requests')->where('booking_id', $booking)->count());

        [$second] = $this->confirmedUnpaid();
        $this->passDeadline($second);
        $results = $this->race($second, fn () => app(DeferredPaymentExpiry::class)->expire($second));
        sort($results);
        $this->assertSame([false, true], $results);
        $this->assertSame(1, DB::table('rt_cancellation_requests')->where('booking_id', $second)->count());
    }

    public function test_two_outbox_workers_send_one_confirmation(): void
    {
        [$booking] = $this->confirmedUnpaid();
        $event = DB::table('rt_outbox_events')->where('event_key', "confirmed-unpaid:$booking")->value('id');
        DB::table('rt_outbox_events')->where('id', $event)->update(['state' => 'pending', 'attempts' => 0]);
        file_put_contents($this->dir.'/mail', '');
        $this->race($booking, fn () => app(DeferredPaymentOutbox::class)->deliver($event) ?? 'done');
        $this->assertCount(1, file($this->dir.'/mail'));
        $this->assertSame('sent', DB::table('rt_outbox_events')->where('id', $event)->value('state'));
    }
}
