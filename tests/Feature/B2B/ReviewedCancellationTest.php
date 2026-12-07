<?php

namespace Tests\Feature\B2B;

use App\Models\User;
use App\Services\Bookings\BookingCancellationService;
use App\Services\Bookings\RoyalCancellationPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

final class ReviewedCancellationTest extends TestCase
{
    use DatabaseTransactions, B2BBookingApiFixtures;

    private array $policy;
    private array $cancelReply = ['status' => 'processing'];
    private array $order = [];
    private int $cancels = 0;
    private bool $lookupFailsAfterDispatch = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        config(['mail.default' => 'array', 'mail.from.address' => 'test@example.test',
            'booking_mail.royal_inbox' => 'accounting@example.test']);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 12:00:00 UTC'));
        $this->policy = $this->terms(now()->addHours(49)->toIso8601String());
        Http::preventStrayRequests();
        Http::fake([
            '*/hotel/order/info/' => function ($request) {
                if ($this->lookupFailsAfterDispatch && $this->cancels > 0) {
                    return Http::response([], 503);
                }

                return Http::response(['status' => 'ok', 'data' => ['orders' => [[
                    'partner_data' => ['order_id' => $request['search']['partner_order_ids'][0]],
                    'cancellation_info' => $this->policy,
                ] + $this->order]]]);
            },
            '*/hotel/order/cancel/' => function () {
                $this->cancels++;

                return Http::response($this->cancelReply);
            },
        ]);
    }

    private function royalAdmin(): User
    {
        $admin = User::factory()->create();
        DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true]);
        DB::table('rt_user_roles')->insert([
            'user_id' => $admin->id,
            'role_id' => DB::table('rt_roles')->where('code', 'super_admin')->where('portal', 'admin')->value('id'),
        ]);

        return $admin;
    }

    private function terms(string $deadline, string $fee = '20.00'): array
    {
        return ['free_cancellation_before' => $deadline, 'policies' => [
            ['start_at' => null, 'end_at' => $deadline, 'penalty' => $this->money('0.00')],
            ['start_at' => $deadline, 'end_at' => null, 'penalty' => $this->money($fee)],
        ]];
    }

    private function money(string $amount): array
    {
        return ['amount' => $amount, 'currency_code' => 'USD'];
    }

    private function confirmedBooking(): array
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $id = $this->createDraft($user, $token, $company);
        $ok = ['status' => 'ok', 'error' => null, 'data' => null];
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [$ok], 'status' => [$ok]]);
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$id/confirm", ['accept_price' => true])->assertOk()
            ->assertJsonPath('status', 'confirmed');
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance(\App\Services\Suppliers\RateHawk\RateHawkClient::class);

        return [$id, $company, $user, $token];
    }

    private function postCancellation(string $id, string $token, array $extras = [])
    {
        $path = "/api/v1/b2b/bookings/$id";
        $quote = $this->withToken($token)->postJson("$path/cancellation-preview")->assertOk()->json('data');
        $this->assertArrayNotHasKey('supplier_deadline', $quote);
        $this->assertArrayNotHasKey('penalty', $quote);

        return $this->postJson("$path/cancel", [
            'reason' => 'Test cancellation', 'preview_token' => $quote['preview_token'], 'accept_cancellation_terms' => true,
        ] + $extras);
    }

    public function test_deadlines_and_penalty_tiers(): void
    {
        $policy = RoyalCancellationPolicy::fromSupplier($this->terms('2026-12-08T15:00:00+02:00'));
        $this->assertSame('2026-12-08T13:00:00.000000+00:00', $policy['supplier_deadline']);
        foreach ([
            '2026-12-06 12:59:59' => 'free_cancellation',
            '2026-12-06 13:00:00' => 'free_cancellation',
            '2026-12-06 13:00:01' => 'conditional',
            '2026-12-08 13:00:00' => 'partial_refund',
            '2026-12-08 13:00:01' => 'partial_refund',
        ] as $timestamp => $type) {
            $this->travelTo(CarbonImmutable::parse($timestamp, 'UTC'));
            $this->assertSame($type, RoyalCancellationPolicy::evaluate($policy, 4200, 'USD')['type']);
        }
        $this->assertSame('non_refundable', RoyalCancellationPolicy::evaluate(
            RoyalCancellationPolicy::fromSupplier($this->terms('2026-12-08T13:00:00Z', '42.00')), 4200, 'USD',
        )['type']);
        $this->assertFalse(RoyalCancellationPolicy::evaluate(null, 4200, 'USD')['verified']);
    }

    public function test_rate_contract_selects_each_tier_and_preserves_supplier_confidentiality(): void
    {
        $deadline = '2026-12-07T10:00:00Z';
        $next = '2026-12-08T10:00:00Z';
        $rate = ['payment_options' => ['payment_types' => [[
            'type' => 'deposit', 'currency_code' => 'USD', 'amount' => '70.00',
            'cancellation_penalties' => ['free_cancellation_before' => $deadline, 'policies' => [
                ['start_at' => null, 'end_at' => $deadline, 'amount_charge' => '0.00'],
                ['start_at' => $deadline, 'end_at' => $next, 'amount_charge' => '25.00', 'amount_show' => '99.00'],
                ['start_at' => $next, 'end_at' => null, 'amount_charge' => '70.00'],
            ]],
        ]]]];
        foreach ([
            '2026-12-05 10:00:00' => 'free_cancellation', '2026-12-05 10:00:01' => 'conditional',
            '2026-12-07 10:00:00' => 'partial_refund', '2026-12-08 10:00:00' => 'non_refundable',
        ] as $instant => $type) {
            $this->travelTo(CarbonImmutable::parse($instant, 'UTC'));
            $public = RoyalCancellationPolicy::publicRate($rate);
            $this->assertSame($type, $public['type']);
            $this->assertSame('2026-12-05T10:00:00.000000+00:00', $public['free_cancellation_until']);
            $this->assertArrayNotHasKey('penalty', $public);
            $this->assertStringNotContainsString($deadline, json_encode($public));
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00 UTC'));
        $this->assertFalse(RoyalCancellationPolicy::evaluate(RoyalCancellationPolicy::extract($rate), 7000, 'EUR')['verified']);
    }

    private function assertRoyalNotices(array $labels): void
    {
        $this->travel(3)->minutes();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $messages = Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($mail) => $mail->getOriginalMessage());
        foreach ($labels as $label) {
            $matching = $messages->filter(fn ($message) => str_starts_with($message->getSubject(), 'Royal Vacation | ' . $label . ' |'));
            $this->assertCount(1, $matching);
            $this->assertSame('agent@example.com', $matching->first()->getTo()[0]->getAddress());
            $this->assertStringNotContainsString('supplier deadline', strtolower($matching->first()->getHtmlBody()));
        }
    }

    public function test_free_confirmation_and_full_refund_require_approval_and_send_once(): void
    {
        [$id, $company, $user, $token] = $this->confirmedBooking();
        $confirmedBalance = $this->wallet($company)->wallet_cents;
        $request = $this->postCancellation($id, $token)->assertAccepted()->assertJsonPath('data.status', 'pending_supplier')->json('data.id');
        $this->postCancellation($id, $token)->assertAccepted()->assertJsonPath('data.id', $request);
        $this->assertSame(1, $this->cancels);

        $this->order = ['status' => 'cancelled', 'amount_payable' => $this->money('0.00'), 'amount_refunded' => $this->money('42.00')];
        $this->travel(3)->minutes();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'refund_status' => 'pending_review', 'supplier_refund_cents' => 4200]);
        $this->assertSame($confirmedBalance, $this->wallet($company)->wallet_cents);
        $this->assertPrivateCancelledInvoice($id, $token, 'pending_review', null, null);

        $service = app(BookingCancellationService::class);
        $admin = $this->royalAdmin();
        $this->withoutVite()->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->withSession(['auth_portal' => 'admin'])->actingAs($admin, 'web');
        $this->get(route('admin.account-review.index', ['refund_status' => 'pending_review']))
            ->assertOk()->assertSee(DB::table('rt_bookings')->where('id', $id)->value('booking_no'));
        $refund = route('admin.bookings.cancellation.refund', [$id, $request]);
        $this->postJson($refund, ['action' => 'adjust', 'amount_cents' => 4621, 'reason' => 'Over capture'])
            ->assertUnprocessable();
        $this->post($refund, ['action' => 'approve_full'])->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->assertPrivateCancelledInvoice($id, $token, 'full_approved', 4620, null);
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $service->settle($request);
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'refund_status' => 'completed', 'settled_refund_cents' => 4620]);
        $this->assertSame(50000, (int) $this->wallet($company)->wallet_cents);
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:refund")->count());
        $this->assertPrivateCancelledInvoice($id, $token, 'completed', 4620, 4620);

        $this->travel(3)->minutes();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $transport = Mail::mailer()->getSymfonyTransport();
        $count = $transport->messages()->count();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertSame($count, $transport->messages()->count());
        $notices = $transport->messages()->filter(fn ($mail) => str_starts_with($mail->getOriginalMessage()->getSubject(), 'Royal Vacation |'));
        $this->assertCount(6, $notices);
        foreach (['Full refund approved', 'Refund processing', 'Refund completed'] as $label) {
            $this->assertCount(1, $notices->filter(fn ($mail) => str_starts_with($mail->getOriginalMessage()->getSubject(), 'Royal Vacation | '.$label.' |')));
        }
        foreach ($notices as $mail) {
            $message = $mail->getOriginalMessage();
            $this->assertSame('agent@example.com', $message->getTo()[0]->getAddress());
            $this->assertStringContainsString('USD 55.00', $message->getHtmlBody());
            foreach (['42.00', '46.20', 'agency wallet', 'estimated cancellation charge', 'customer refund:'] as $private) {
                $this->assertStringNotContainsString($private, strtolower($message->getHtmlBody()));
            }
            $this->assertStringNotContainsString('supplier deadline', strtolower($message->getHtmlBody()));
        }

        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->withSession(['auth_portal' => 'admin'])->actingAs($admin, 'web')
            ->get(route('admin.bookings.show', $id))->assertOk()
            ->assertSee('Approved agency wallet refund 46.20 USD')
            ->assertSee('Settled agency wallet refund 46.20 USD')
            ->assertSee('Supplier refund USD 42.00');
    }

    private function assertPrivateCancelledInvoice(string $id, string $token, string $status, ?int $approved, ?int $settled): void
    {
        $path = "/api/v1/b2b/bookings/$id";
        $data = $this->withToken($token)->getJson("$path/invoice")->assertOk()
            ->assertJsonPath('data.total', self::SELLING)
            ->assertJsonMissingPath('data.cancellation.agency_wallet_refund_status')
            ->assertJsonMissingPath('data.cancellation.agency_wallet_refund_cents')
            ->json('data');
        $this->assertSame([
            'status' => 'cancelled',
            'customer_refund_amount' => null,
            'customer_cancellation_charge' => null,
        ], $data['cancellation']);
        $download = $this->get("$path/invoice/download")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $download->getContent());

        $this->getJson("$path/cancellation-status")->assertOk()
            ->assertJsonPath('data.refund_status', $status)
            ->assertJsonPath('data.approved_refund_cents', $approved)
            ->assertJsonPath('data.settled_refund_cents', $settled)
            ->assertJsonPath('data.refund_destination', 'agency_wallet');
    }

    public function test_partial_refund_requires_renewal_and_adjustment_and_can_retry_failed_settlement(): void
    {
        [$id, $company, $user, $token] = $this->confirmedBooking();
        $deadline = now()->subHour()->toIso8601String();
        $this->policy = $this->terms($deadline);
        $request = $this->postCancellation($id, $token)->assertAccepted()->assertJsonPath('data.type', 'partial_refund')
            ->assertJsonPath('data.status', 'pending_admin')->json('data.id');
        $this->policy = $this->terms($deadline, '25.00');
        $service = app(BookingCancellationService::class);
        $service->decideCancellation($id, $request, $user->id, true, null);
        $this->assertSame('awaiting_acceptance', $service->latest($id)['status']);
        $this->assertSame(0, $this->cancels);

        $this->postCancellation($id, $token)->assertAccepted()->assertJsonPath('data.id', $request);
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('25.00'), 'amount_refunded' => $this->money('17.00')]];
        $service->decideCancellation($id, $request, $user->id, true, null);
        $this->assertSame(1, $this->cancels);
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'supplier_refund_cents' => 1700]);
        $service->decideRefund($id, $request, $user->id, 'adjust', 1500, 'Approved eligible agency amount');
        $previous = $this->wallet($company)->wallet_cents;
        DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->update(['currency' => 'EGP']);
        $service->settle($request);
        $this->assertSame('failed', $service->latest($id)['refund_status']);
        $this->assertSame($previous, $this->wallet($company)->wallet_cents);
        DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->update(['currency' => 'USD']);
        $service->decideRefund($id, $request, $user->id, 'retry', null, 'Currency reconciled');
        $service->settle($request);
        $this->assertSame(1500, (int) $service->latest($id)['settled_refund_cents']);
        $this->assertSame((int) $previous + 1500, (int) $this->wallet($company)->wallet_cents);
        $this->assertRoyalNotices(['Cancellation approved', 'Partial refund approved', 'Refund failed']);
    }

    public function test_supplier_rejection_and_admin_authorization(): void
    {
        [$id, , $user, $token] = $this->confirmedBooking();
        [, $foreign] = $this->member($this->company(), 'company_admin');
        $this->withToken($foreign)->getJson("/api/v1/b2b/bookings/$id/cancellation-status")->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->policy = $this->terms(now()->subHour()->toIso8601String(), '42.00');
        $this->cancelReply = ['status' => 'error', 'error' => 'order_not_cancellable'];
        $this->order = ['status' => 'completed'];
        $request = $this->postCancellation($id, $token, ['accept_non_refundable' => true])
            ->assertAccepted()->assertJsonPath('data.type', 'non_refundable')->json('data.id');
        $this->withSession(['auth_portal' => 'admin'])->actingAs($user)
            ->post(route('admin.bookings.cancellation.decide', [$id, $request]), ['action' => 'approve'])
            ->assertForbidden();

        $admin = $this->royalAdmin();
        $this->withSession(['auth_portal' => 'admin'])->actingAs($admin)
            ->post(route('admin.bookings.cancellation.decide', [$id, $request]), ['action' => 'approve'])
            ->assertRedirect();
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'status' => 'rejected']);
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'confirmed']);
        $this->assertRoyalNotices(['Cancellation rejected']);
    }

    public function test_definitive_supplier_denial_survives_failed_confirmation_lookup(): void
    {
        [$id, , $actor, $token] = $this->confirmedBooking();
        $this->policy = $this->terms(now()->subHour()->toIso8601String(), '42.00');
        $this->cancelReply = ['status' => 'error', 'error' => 'order_not_cancellable'];
        $this->order = ['status' => 'completed'];
        $this->lookupFailsAfterDispatch = true;
        $request = $this->postCancellation($id, $token, ['accept_non_refundable' => true])->assertAccepted()->json('data.id');
        app(BookingCancellationService::class)->decideCancellation($id, $request, $actor->id, true, null);
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'status' => 'pending_supplier']);

        $this->travel(3)->minutes();
        $this->lookupFailsAfterDispatch = false;
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'status' => 'rejected', 'refund_status' => null]);
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'confirmed']);
        $this->assertSame(1, $this->cancels);
    }

    public function test_royal_can_reject_before_dispatch_without_recording_a_zero_supplier_refund(): void
    {
        [$id, , , $token] = $this->confirmedBooking();
        $this->policy = $this->terms(now()->subHour()->toIso8601String(), '42.00');
        $request = $this->postCancellation($id, $token, ['accept_non_refundable' => true])->assertAccepted()->json('data.id');
        $admin = $this->royalAdmin();
        $this->withoutToken()->withSession(['auth_portal' => 'admin'])->actingAs($admin, 'web')
            ->post(route('admin.bookings.cancellation.decide', [$id, $request]), ['action' => 'reject', 'reason' => 'Reviewed'])
            ->assertRedirect();
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'status' => 'rejected', 'refund_status' => null]);
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'confirmed']);
        $this->assertSame(0, $this->cancels);
        $this->assertRoyalNotices(['Cancellation rejected']);
    }

    public function test_non_refundable_waits_for_admin_then_has_safe_recovery_for_unconfirmed_dispatch(): void
    {
        [$id, $company, , $token] = $this->confirmedBooking();
        $balance = $this->wallet($company)->wallet_cents;
        $this->policy = $this->terms(now()->subHour()->toIso8601String(), '42.00');
        $this->order = ['status' => 'completed'];
        $request = $this->postCancellation($id, $token, ['accept_non_refundable' => true])
            ->assertAccepted()->assertJsonPath('data.next_action', 'royal_cancellation_review')->json('data.id');
        $this->assertSame(0, $this->cancels);
        $admin = $this->royalAdmin();
        $path = route('admin.bookings.cancellation.decide', [$id, $request]);
        $this->withoutToken()->withSession(['auth_portal' => 'admin'])->actingAs($admin, 'web')
            ->post($path, ['action' => 'approve'])->assertRedirect();
        $this->assertSame(1, $this->cancels);
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'status' => 'pending_supplier']);
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'confirmed']);

        $this->travel(16)->minutes();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'status' => 'manual_review']);
        $this->post($path, ['action' => 'reject', 'reason' => 'Cannot reject after dispatch'])->assertConflict();
        $this->order = ['status' => 'cancelled', 'amount_payable' => $this->money('42.00'), 'amount_refunded' => $this->money('0.00')];
        $this->post($path, ['action' => 'recheck'])->assertRedirect();
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'status' => 'cancelled', 'refund_status' => 'not_required']);
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'cancelled']);
        $this->assertSame(1, $this->cancels);
        $this->assertSame($balance, $this->wallet($company)->wallet_cents);
        $this->assertRoyalNotices(['Cancellation request submitted', 'Cancellation pending confirmation', 'Cancellation approved', 'Non-refundable cancellation']);
    }

    public function test_zero_refund_requires_verified_supplier_result_and_rejection_never_reverses_cancellation(): void
    {
        [$id, $company, $actor, $token] = $this->confirmedBooking();
        $service = app(BookingCancellationService::class);
        $balance = $this->wallet($company)->wallet_cents;
        $this->policy = $this->terms(now()->subHour()->toIso8601String(), '42.00');
        $request = $this->postCancellation($id, $token, ['accept_non_refundable' => true])->assertAccepted()->json('data.id');
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('42.00'), 'amount_refunded' => ['amount' => '0.00', 'currency_code' => 'EUR']]];
        $service->decideCancellation($id, $request, $actor->id, true, null);
        $this->assertSame('pending_review', $service->latest($id)['refund_status']);

        $this->order = ['status' => 'cancelled', 'amount_payable' => $this->money('42.00'), 'amount_refunded' => $this->money('0.00')];
        $service->verifyRefund($id, $request, $actor->id);
        $this->assertSame('not_required', $service->latest($id)['refund_status']);
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'cancelled']);
        $this->assertSame($balance, $this->wallet($company)->wallet_cents);

        try {
            $service->decideCancellation($id, $request, $actor->id, false, 'Late decision');
            $this->fail('A confirmed cancellation cannot be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->assertRoyalNotices(['Non-refundable cancellation']);
    }

    public function test_refund_rejection_records_actor_and_reason_without_credit(): void
    {
        [$id, $company, $actor, $token] = $this->confirmedBooking();
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('0.00'), 'amount_refunded' => $this->money('42.00')]];
        $request = $this->postCancellation($id, $token)->assertAccepted()->json('data.id');
        $service = app(BookingCancellationService::class);
        $balance = $this->wallet($company)->wallet_cents;
        $service->decideRefund($id, $request, $actor->id, 'reject', null, 'Decision reviewed');
        $service->settle($request);
        $this->assertSame('rejected', $service->latest($id)['refund_status']);
        $this->assertSame('cancelled', $service->latest($id)['status']);
        $this->assertSame($balance, $this->wallet($company)->wallet_cents);
        $this->assertDatabaseHas('rt_cancellation_events', ['request_id' => $request, 'event' => 'refund_rejected', 'actor_id' => $actor->id, 'reason' => 'Decision reviewed']);
    }

    public function test_notification_retry_does_not_repeat_supplier_or_wallet_operations(): void
    {
        [$id, $company, , $token] = $this->confirmedBooking();
        $balance = $this->wallet($company)->wallet_cents;
        \Illuminate\Support\Facades\Cache::put('ratehawk:hotel-content:sandbox:en:123456', ['name' => 'Cancellation Test Hotel'], 600);
        $eventGroup = $this->postCancellation($id, $token)->assertAccepted()->json('data.id');
        $failRender = true;
        \Illuminate\Support\Facades\View::composer('emails.cancellation-status', function () use (&$failRender): void {
            if ($failRender) {
                throw new \RuntimeException('Simulated pre-transport failure');
            }
        });
        $this->travel(61)->seconds();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $event = DB::table('rt_cancellation_events')->where('request_id', $eventGroup)->where('event', 'request_submitted');
        $this->assertSame('pending', $event->value('mail_state'));
        $old = json_decode($event->value('details'), true, flags: JSON_THROW_ON_ERROR);
        $old['mail'] += ['paid' => 4620, 'charge' => 1122, 'approved' => 2525, 'settled' => 3636];
        (clone $event)->update(['details' => json_encode($old, JSON_THROW_ON_ERROR)]);

        $failRender = false;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSent::class, function ($mail): void {
            if (str_contains($mail->message->getSubject(), 'Cancellation request submitted')) {
                throw new \RuntimeException('Simulated ambiguous mail result');
            }
        });
        $this->travel(61)->seconds();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertSame('review', $event->value('mail_state'));
        $notice = Mail::mailer()->getSymfonyTransport()->messages()->first(fn ($mail) => str_contains(
            $mail->getOriginalMessage()->getSubject(), 'Cancellation request submitted'
        ));
        $body = $notice->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('Cancellation Test Hotel', $body);
        $this->assertStringContainsString('USD 55.00', $body);
        foreach (['46.20', '11.22', '25.25', '36.36'] as $private) {
            $this->assertStringNotContainsString($private, $body);
        }
        $this->artisan('royal:reconcile-cancellations', ['--retry-mail' => $event->value('id')])->assertFailed();
        $count = Mail::mailer()->getSymfonyTransport()->messages()->count();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertSame($count, Mail::mailer()->getSymfonyTransport()->messages()->count());
        $this->assertSame(1, $this->cancels);
        $this->assertSame($balance, $this->wallet($company)->wallet_cents);
    }
}
