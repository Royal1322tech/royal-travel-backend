<?php

namespace Tests\Support;

use App\Models\User;
use App\Services\Bookings\Deferred\DeferredPaymentExpiry;
use App\Services\Bookings\Deferred\DeferredPayments;
use App\Services\Suppliers\RateHawk\RateHawkClient;
use App\Support\DatabaseClock;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Mockery;
use Symfony\Component\Mime\Email;
use Throwable;

/** Pay later fixtures on top of B2BBookingApiFixtures: mocked supplier, captured mail, isolated database only. */
trait DeferredPaymentFixtures
{
    /** @var list<Email> */
    protected array $sentMail = [];

    protected const OK = ['status' => 'ok', 'error' => null, 'data' => null];

    protected function setUpDeferred(bool $gates = true): void
    {
        $this->setUpB2BFixtures();
        config(['deferred_payment.ratehawk_enabled' => $gates, 'deferred_payment.offline_enabled' => $gates,
            'mail.default' => 'array', 'mail.from.address' => 'qa@example.test', 'booking_mail.royal_inbox' => 'royal@example.test',
            'offline.operations_mailbox' => 'operations@example.test']);
        DB::table('rt_loyalty_rules')->whereNull('company_id')->where('currency', 'USD')->update(['effective_from' => now()->subDay()]);
        Event::listen(MessageSent::class, function (MessageSent $event): void {
            $this->sentMail[] = $event->message;
        });
    }

    protected function setClock(?CarbonImmutable $time): void
    {
        if ($time === null) {
            $this->app->forgetInstance(DatabaseClock::class);
        } else {
            $this->app->instance(DatabaseClock::class, new class($time) extends DatabaseClock
            {
                public function __construct(private CarbonImmutable $time) {}

                public function now(): CarbonImmutable
                {
                    return $this->time;
                }
            });
        }
    }

    protected function penalties(CarbonImmutable $cutoff, string $early = '0.00', bool $order = false): array
    {
        $tier = fn (?string $start, ?string $end, string $amount) => ['start_at' => $start, 'end_at' => $end]
            + ($order ? ['penalty' => ['amount' => $amount, 'currency_code' => 'USD']] : ['amount_charge' => $amount, 'amount_show' => $amount]);
        $at = $cutoff->utc()->format('Y-m-d\TH:i:s');

        return ['free_cancellation_before' => $at, 'policies' => [$tier(null, $at, $early), $tier($at, null, '42.00')]];
    }

    protected function cutoff(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->addDays(20)->startOfSecond();
    }

    protected function freeRate(CarbonImmutable $cutoff, string $early = '0.00'): array
    {
        $rate = $this->prebookRate();
        $rate['payment_options']['payment_types'][0]['cancellation_penalties'] = $this->penalties($cutoff, $early);

        return $rate;
    }

    protected function submitDraft(User $user, string $token, string $company, array $rate, ?string $mode = 'pay_later', ?string $key = null, ?array $body = null)
    {
        $this->supplierId();
        $body ??= $this->draftBody($this->review($user, $company, ['rate' => $rate])) + ($mode === null ? [] : ['payment_mode' => $mode]);
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->withHeader('Idempotency-Key', $key ?? 'draft-'.Str::random(20))->postJson('/api/v1/b2b/bookings/draft', $body);
    }

    /** $handlers: form|finish|status|info|cancel => fn (array $payload) => array. Missing handlers fail the call. */
    protected function supplier(array $handlers, ?int $orderId = null): object
    {
        $orderId ??= random_int(10000000, 99999999);
        $recorder = new class
        {
            public array $calls = [];

            public function count(string $kind): int
            {
                return count(array_filter($this->calls, fn ($call) => $call === $kind));
            }
        };
        $handlers += ['form' => fn ($p) => ['status' => 'ok', 'error' => null, 'data' => ['order_id' => $orderId, 'partner_order_id' => $p['partner_order_id'],
            'payment_types' => [['type' => 'deposit', 'amount' => '42.00', 'currency_code' => 'USD', 'is_need_credit_card_data' => false]],
            'is_gender_specification_required' => false]],
            'finish' => fn () => self::OK, 'status' => fn () => self::OK];
        $client = Mockery::mock(RateHawkClient::class);
        $client->shouldReceive('post')->andReturnUsing(function (string $path, array $payload) use ($handlers, $recorder) {
            $kind = match (true) {
                str_ends_with($path, '/booking/form/') => 'form',
                str_ends_with($path, '/booking/finish/') => 'finish',
                str_ends_with($path, '/booking/finish/status/') => 'status',
                str_ends_with($path, '/order/info/') => 'info',
                str_ends_with($path, '/order/cancel/') => 'cancel',
                default => $path,
            };
            $recorder->calls[] = $kind;
            $result = ($handlers[$kind] ?? throw new \RuntimeException("No supplier response for $kind"))($payload);

            return $result instanceof Throwable ? throw $result : $result;
        });
        $this->app->instance(RateHawkClient::class, $client);

        return $recorder;
    }

    protected function info(CarbonImmutable $cutoff, string $status = 'completed', string $early = '0.00', array $extra = []): \Closure
    {
        return fn (array $payload) => ['status' => 'ok', 'data' => ['orders' => [[
            'partner_data' => ['order_id' => $payload['search']['partner_order_ids'][0]], 'status' => $status,
            'cancellation_info' => $this->penalties($cutoff, $early, true)] + $extra]]];
    }

    protected function cancelled(string $charge = '0.00'): array
    {
        return ['status' => 'ok', 'error' => null, 'data' => ['status' => 'cancelled',
            'amount_payable' => ['amount' => $charge, 'currency_code' => 'USD'],
            'amount_refunded' => ['amount' => bcsub('42.00', $charge, 2), 'currency_code' => 'USD']]];
    }

    /** Confirmed and unpaid RateHawk booking through the real API. @return array{0:string,1:string,2:User,3:string,4:CarbonImmutable} */
    protected function confirmedUnpaid(int $walletCents = 50000): array
    {
        $company = $this->company($walletCents);
        [$user, $token] = $this->member($company, 'company_admin');
        $cutoff = $this->cutoff();
        $booking = $this->submitDraft($user, $token, $company, $this->freeRate($cutoff))->assertCreated()->json('booking_id');
        $this->supplier(['info' => $this->info($cutoff)]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])
            ->assertOk()->assertJsonPath('status', 'confirmed');
        $this->app['auth']->forgetGuards();

        return [$booking, $company, $user, $token, $cutoff];
    }

    protected function pay(string $booking, string $token, array $body = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/pay", $body);
    }

    protected function deferred(string $booking): object
    {
        return DB::table('rt_booking_deferred_payments')->where('booking_id', $booking)->firstOrFail();
    }

    /** Moves the frozen deadline past the real PostgreSQL clock. Only possible here: the trigger protects live rows. */
    protected function passDeadline(string $booking, string $by = '1 minute'): void
    {
        DB::statement('SET session_replication_role = replica');
        DB::update('UPDATE rt_booking_deferred_payments SET deadline_at = clock_timestamp() - ?::interval WHERE booking_id = ?', [$by, $booking]);
        DB::statement('SET session_replication_role = origin');
    }

    protected function process(): array
    {
        return app(DeferredPaymentExpiry::class)->run(50);
    }

    /** Makes every backoff due, as if the time had passed. */
    protected function dueNow(string $booking): void
    {
        DB::table('rt_booking_deferred_payments')->where('booking_id', $booking)->update(['next_attempt_at' => null]);
    }

    /** @return list<string> "recipient|subject" of captured mail */
    protected function mailTo(string $recipient): array
    {
        return array_values(array_map(fn ($m) => $m->getSubject(), array_filter($this->sentMail,
            fn ($m) => in_array($recipient, array_map(fn ($a) => $a->getAddress(), $m->getTo()), true))));
    }

    protected function assertNoMoneyMoved(string $booking, string $company, int $wallet = 50000): void
    {
        $account = $this->wallet($company);
        $this->assertSame($wallet, (int) $account->wallet_cents);
        $this->assertSame(0, (int) $account->wallet_reserved_cents);
        $this->assertSame(0, DB::table('rt_financial_reservations')->where('booking_id', $booking)->count());
        $this->assertSame(0, DB::table('rt_b2b_finance_entries')->where('company_id', $company)->count());
        $this->assertSame(0, DB::table('rt_loyalty_booking_awards')->where('booking_id', $booking)->count());
    }

    protected function payments(): DeferredPayments
    {
        return app(DeferredPayments::class);
    }
}
