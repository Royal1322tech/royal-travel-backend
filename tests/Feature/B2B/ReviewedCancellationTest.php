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

    /** Exactly these customer notices (one each) and no other customer email; internal notices go to the Royal inbox only. */
    private function assertRoyalNotices(array $labels): void
    {
        $this->travel(3)->minutes();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $messages = Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($mail) => $mail->getOriginalMessage());
        $customer = $messages->filter(fn ($message) => str_starts_with($message->getSubject(), 'Royal Vacation |'));
        $this->assertCount(count($labels), $customer, 'one consolidated customer email per outcome');
        foreach ($labels as $label) {
            $matching = $customer->filter(fn ($message) => str_starts_with($message->getSubject(), 'Royal Vacation | ' . $label . ' |'));
            $this->assertCount(1, $matching);
            $this->assertSame('agent@example.com', $matching->first()->getTo()[0]->getAddress());
            $body = strtolower($matching->first()->getHtmlBody());
            foreach (['supplier deadline', '42.00', '46.20', 'agency wallet', 'commission'] as $private) {
                $this->assertStringNotContainsString($private, $body);
            }
        }
        foreach ($messages->filter(fn ($message) => str_starts_with($message->getSubject(), 'Royal internal |')) as $internal) {
            $this->assertSame('accounting@example.test', $internal->getTo()[0]->getAddress());
        }
    }

    private function internalNotices(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($mail) => $mail->getOriginalMessage()->getSubject())
            ->filter(fn ($subject) => str_starts_with($subject, 'Royal internal |'))->values()->all();
    }

    public function test_free_cancellation_refunds_the_full_capture_automatically_and_sends_one_outcome_email(): void
    {
        [$id, $company, , $token] = $this->confirmedBooking();
        $this->assertSame(50000 - 5500, (int) $this->wallet($company)->wallet_cents, 'the wallet is charged the 55.00 selling price');
        $request = $this->postCancellation($id, $token)->assertAccepted()->assertJsonPath('data.status', 'pending_supplier')->json('data.id');
        $this->postCancellation($id, $token)->assertAccepted()->assertJsonPath('data.id', $request);
        $this->assertSame(1, $this->cancels);

        // Supplier confirms with no charge: the full original capture is refunded without Finance approval.
        $this->order = ['status' => 'cancelled', 'amount_payable' => $this->money('0.00'), 'amount_refunded' => $this->money('42.00')];
        $this->travel(3)->minutes();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'refund_status' => 'completed',
            'supplier_refund_cents' => 4200, 'approved_refund_cents' => 5500, 'settled_refund_cents' => 5500, 'refund_approved_by' => null]);
        $this->assertSame(50000, (int) $this->wallet($company)->wallet_cents);
        $entry = DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:refund")->get();
        $this->assertCount(1, $entry);
        $this->assertSame(5500, (int) $entry[0]->amount_cents);
        $this->assertNull($entry[0]->actor_id);
        $this->assertStringStartsWith('Automatic free-cancellation refund', $entry[0]->reason);
        $this->assertDatabaseHas('rt_cancellation_events', ['request_id' => $request, 'event' => 'full_refund_auto_approved']);
        $this->assertPrivateCancelledInvoice($id, $token, 'completed', 5500, 5500);

        // Reconciliation again: no second credit, no second email.
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertRoyalNotices(['Booking cancelled']);
        $transport = Mail::mailer()->getSymfonyTransport();
        $count = $transport->messages()->count();
        $this->travel(3)->minutes();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertSame($count, $transport->messages()->count());
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:refund")->count());
        $notice = $transport->messages()->first(fn ($mail) => str_starts_with($mail->getOriginalMessage()->getSubject(), 'Royal Vacation |'))->getOriginalMessage();
        $this->assertStringContainsString('Booking total</dt><dd>USD 55.00', $notice->getHtmlBody());
        $this->assertStringNotContainsString('Refund amount', $notice->getHtmlBody());
        $this->assertSame([], $this->internalNotices(), 'no Royal action needed');

        $admin = $this->royalAdmin();
        $this->withoutVite()->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->withSession(['auth_portal' => 'admin'])->actingAs($admin, 'web')
            ->get(route('admin.bookings.show', $id))->assertOk()
            ->assertSee('Approved agency wallet refund 55.00 USD')
            ->assertSee('Settled agency wallet refund 55.00 USD')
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

        $this->assertRoyalNotices(['Cancellation terms changed']);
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
        // "Terms changed" asks the agency to accept again (action required, not an intermediate status).
        $this->assertRoyalNotices(['Cancellation terms changed', 'Booking cancelled']);
        $customer = Mail::mailer()->getSymfonyTransport()->messages()->first(fn ($mail) => str_starts_with($mail->getOriginalMessage()->getSubject(), 'Royal Vacation | Booking cancelled'));
        $this->assertStringNotContainsString('Refund amount', $customer->getOriginalMessage()->getHtmlBody(), 'a partial agency refund is not a verified customer refund');
        $internal = $this->internalNotices();
        foreach (['awaiting Royal approval', 'awaiting Finance review', 'failed and needs recovery'] as $action) {
            $expected = $action === 'awaiting Royal approval' ? 2 : 1;
            $this->assertCount($expected, array_filter($internal, fn ($subject) => str_contains($subject, $action)), $action);
        }
    }

    public function test_each_material_revision_requests_fresh_acceptance_without_dispatch(): void
    {
        [$id, , $user, $token] = $this->confirmedBooking();
        $deadline = now()->subHour()->toIso8601String();
        $this->policy = $this->terms($deadline, '21.00');
        $request = $this->postCancellation($id, $token)->assertAccepted()->json('data.id');
        $service = app(BookingCancellationService::class);
        foreach (['24.00', '27.00'] as $fee) {
            $this->policy = $this->terms($deadline, $fee);
            $service->decideCancellation($id, $request, $user->id, true, null);
            $this->assertSame('awaiting_acceptance', $service->latest($id)['status']);
            $this->travel(3)->minutes();
            $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
            $this->postCancellation($id, $token)->assertAccepted()->assertJsonPath('data.status', 'pending_admin');
        }
        $this->assertSame(0, $this->cancels);
        $messages = Mail::mailer()->getSymfonyTransport()->messages()
            ->map(fn ($mail) => $mail->getOriginalMessage())
            ->filter(fn ($mail) => str_contains($mail->getSubject(), 'Cancellation terms changed'));
        $this->assertCount(2, $messages);
        foreach ($messages as $notice) {
            $this->assertSame('agent@example.com', $notice->getTo()[0]->getAddress());
            $this->assertStringContainsString('accept them to proceed', $notice->getHtmlBody());
        }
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
        $this->assertRoyalNotices(['Cancellation request declined']);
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
        $this->assertRoyalNotices(['Cancellation request declined']);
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
        $this->assertSame(0, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:refund")->count());
        $this->assertRoyalNotices(['Booking cancelled - no refund']);
        $internal = $this->internalNotices();
        $this->assertCount(1, array_filter($internal, fn ($subject) => str_contains($subject, 'awaiting Royal approval')));
        $this->assertCount(1, array_filter($internal, fn ($subject) => str_contains($subject, 'Supplier cancellation result needs review')));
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
        $this->assertRoyalNotices(['Booking cancelled - no refund']);
    }

    public function test_refund_rejection_records_actor_and_reason_without_credit(): void
    {
        [$id, $company, $actor, $token] = $this->confirmedBooking();
        $this->policy = $this->terms(now()->subHour()->toIso8601String());
        $request = $this->postCancellation($id, $token)->assertAccepted()->assertJsonPath('data.status', 'pending_admin')->json('data.id');
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('20.00'), 'amount_refunded' => $this->money('22.00')]];
        $service = app(BookingCancellationService::class);
        $service->decideCancellation($id, $request, $actor->id, true, null);
        $this->assertSame('pending_review', $service->latest($id)['refund_status']);
        $balance = $this->wallet($company)->wallet_cents;
        $service->decideRefund($id, $request, $actor->id, 'reject', null, 'Decision reviewed');
        $service->settle($request);
        $this->assertSame('rejected', $service->latest($id)['refund_status']);
        $this->assertSame('cancelled', $service->latest($id)['status']);
        $this->assertSame($balance, $this->wallet($company)->wallet_cents);
        $this->assertDatabaseHas('rt_cancellation_events', ['request_id' => $request, 'event' => 'refund_rejected', 'actor_id' => $actor->id, 'reason' => 'Decision reviewed']);
        $this->assertRoyalNotices(['Booking cancelled']);
    }

    public function test_notification_retry_does_not_repeat_supplier_or_wallet_operations(): void
    {
        [$id, $company, , $token] = $this->confirmedBooking();
        \Illuminate\Support\Facades\Cache::put('ratehawk:hotel-content:sandbox:en:123456', ['name' => 'Cancellation Test Hotel'], 600);
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('0.00'), 'amount_refunded' => $this->money('42.00')]];
        $request = $this->postCancellation($id, $token)->assertAccepted()->json('data.id');
        $this->assertSame('completed', app(BookingCancellationService::class)->latest($id)['refund_status']);
        $balance = $this->wallet($company)->wallet_cents;

        // A legacy intermediate notice queued before the consolidation is never sent.
        DB::table('rt_cancellation_events')->insert(['request_id' => $request, 'event' => 'refund_processing', 'details' => json_encode(['mail' => ['reference' => 'X']]),
            'recipient_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('agent@example.com'), 'mail_state' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $ambiguous = DB::table('rt_cancellation_events')->insertGetId(['request_id' => $request, 'event' => 'pending_supplier',
            'recipient_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('agent@example.com'), 'mail_state' => 'review',
            'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(app(\App\Services\Bookings\CancellationActivity::class)->retryReviewed($ambiguous));
        $failRender = true;
        \Illuminate\Support\Facades\View::composer('emails.cancellation-status', function () use (&$failRender): void {
            if ($failRender) {
                throw new \RuntimeException('Simulated pre-transport failure');
            }
        });
        $this->travel(61)->seconds();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $event = DB::table('rt_cancellation_events')->where('request_id', $request)->where('event', 'customer_outcome');
        $this->assertSame('pending', $event->value('mail_state'));
        $this->assertSame('suppressed', DB::table('rt_cancellation_events')->where('request_id', $request)->where('event', 'refund_processing')->whereNotNull('recipient_encrypted')->value('mail_state'));
        $this->assertDatabaseHas('rt_cancellation_events', ['id' => $ambiguous, 'mail_state' => 'review']);
        $old = json_decode($event->value('details'), true, flags: JSON_THROW_ON_ERROR);
        $old['mail'] += ['paid' => 4620, 'charge' => 1122, 'approved' => 2525, 'settled' => 3636];
        (clone $event)->update(['details' => json_encode($old, JSON_THROW_ON_ERROR)]);

        $failRender = false;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSent::class, function ($mail): void {
            if (str_starts_with($mail->message->getSubject(), 'Royal Vacation | Booking cancelled |')) {
                throw new \RuntimeException('Simulated ambiguous mail result');
            }
        });
        $this->travel(61)->seconds();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertSame('review', $event->value('mail_state'));
        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages->filter(fn ($mail) => str_starts_with($mail->getOriginalMessage()->getSubject(), 'Royal Vacation |')));
        $body = $messages->first(fn ($mail) => str_starts_with($mail->getOriginalMessage()->getSubject(), 'Royal Vacation |'))->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('Cancellation Test Hotel', $body);
        $this->assertStringContainsString('USD 55.00', $body);
        foreach (['46.20', '42.00', '11.22', '25.25', '36.36'] as $private) {
            $this->assertStringNotContainsString($private, $body);
        }
        $this->artisan('royal:reconcile-cancellations', ['--retry-mail' => $event->value('id')])->assertFailed();
        $count = Mail::mailer()->getSymfonyTransport()->messages()->count();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $this->assertSame($count, Mail::mailer()->getSymfonyTransport()->messages()->count());
        $this->assertSame(1, $this->cancels);
        $this->assertSame($balance, $this->wallet($company)->wallet_cents);
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:refund")->count());
    }
}
