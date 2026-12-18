<?php

namespace Tests\Feature\B2B;

use App\Exceptions\DeferredPaymentException;
use App\Models\User;
use App\Modules\Bookings\Models\Booking;
use App\Services\Bookings\B2BBookingRefundService;
use App\Services\Bookings\B2BConfirmationInvoice;
use App\Services\Bookings\BookingCancellationService;
use App\Services\Bookings\BookingInvoiceReadService;
use App\Services\Bookings\BookingVoucherService;
use App\Services\Bookings\CancellationActivity;
use App\Services\Bookings\Deferred\DeferredPaymentOutbox;
use App\Services\Bookings\Deferred\DeferredPayments;
use App\Services\Bookings\RoyalCancellationPolicy;
use App\Services\Finance\B2BWalletReservationService;
use App\Services\Finance\BankTopupService;
use App\Services\Hotels\RateHawkBookingOrchestrator;
use App\Services\Loyalty\B2BLoyaltyService;
use App\Services\Pricing\HotelPricingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\B2BBookingApiFixtures;
use Tests\Support\DeferredPaymentFixtures;
use Tests\TestCase;

/** Pay later for RateHawk bookings and the shared payment, expiry and document rules. */
final class DeferredPaymentTest extends TestCase
{
    use B2BBookingApiFixtures, DatabaseTransactions, DeferredPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDeferred();
        $this->withoutVite();
    }

    public function test_evidence_requires_verified_zero_penalty_until_the_cutoff(): void
    {
        $now = CarbonImmutable::now('UTC');
        $cutoff = $this->cutoff();
        $check = fn (array $rate, bool $schedule = true) => RoyalCancellationPolicy::freeCancellationEvidence(RoyalCancellationPolicy::extract($rate), 'USD', $now, $schedule);
        $evidence = $check($this->freeRate($cutoff));
        $this->assertTrue($evidence['supplier_deadline']->equalTo($cutoff));
        $this->assertTrue($evidence['royal_deadline']->equalTo($cutoff->subHours(48)), 'Uses the existing public Royal deadline.');
        $this->assertNull($check($this->prebookRate()), 'Missing policy');
        $this->assertNull($check($this->freeRate($cutoff, '5.00')), 'Charge before the cutoff');

        $rate = $this->freeRate($cutoff);
        $policy = &$rate['payment_options']['payment_types'][0]['cancellation_penalties'];
        $original = $policy;
        $policy['policies'] = [];
        $this->assertNull($check($rate), 'A deadline without tiers is not enough for RateHawk');
        $policy = $original;
        $policy['policies'][0]['start_at'] = $now->addDay()->format('Y-m-d\TH:i:s');
        $this->assertNull($check($rate), 'Uncovered period');
        $policy = $original;
        unset($policy['policies'][0]['amount_charge']);
        $this->assertNull($check($rate), 'Unpriced tier');
        $policy = $original;
        $policy['free_cancellation_before'] = null;
        $this->assertNull($check($rate), 'Non-refundable');
    }

    public function test_one_hour_boundary_is_exact(): void
    {
        $cutoff = $this->cutoff();
        $policy = RoyalCancellationPolicy::extract($this->freeRate($cutoff));
        $deadline = $cutoff->subHours(48);
        $modes = function () use ($policy) {
            return array_column($this->payments()->options('ratehawk', $policy, 'USD'), 'deadline_at', 'mode');
        };
        $this->setClock($deadline->subSeconds(3600));
        $this->assertSame(['pay_now' => null, 'pay_later' => $deadline->format('Y-m-d\TH:i:s\Z')], $modes());
        $this->setClock($deadline->subSeconds(3600)->addMicrosecond());
        $this->assertSame(['pay_now' => null], $modes());
    }

    public function test_prebook_quote_lists_only_verified_options(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        app(HotelPricingService::class)->saveRule('royal_b2b', $company, '10', '0');
        app(HotelPricingService::class)->saveRule('company_b2b', $company, '20', '0');
        $cutoff = $this->cutoff();
        $prebook = function (array $rate) use ($company, $user, $token) {
            $selection = bin2hex(random_bytes(24));
            Cache::put('b2b_ratehawk_selection:'.hash('sha256', $selection), ['environment' => 'sandbox', 'user_id' => $user->id,
                'company_id' => $company, 'hid' => 123456, 'search' => [], 'currency' => 'USD', 'rate' => ['supplier' => ['book_hash' => 'h-fixture-hash']]], 600);
            $this->supplier(['/api/b2b/v3/hotel/prebook/' => fn () => ['status' => 'ok', 'data' => ['changes' => ['price_changed' => false],
                'hotels' => [['id' => 'test_hotel', 'hid' => 123456, 'rates' => [$rate]]]]]]);
            $this->app['auth']->forgetGuards();

            return $this->withToken($token)->postJson('/api/v1/b2b/hotels/rooms/prebook', ['selection_token' => $selection])->assertOk();
        };
        $prebook($this->freeRate($cutoff))->assertJsonPath('payment_options', [['mode' => 'pay_now', 'deadline_at' => null],
            ['mode' => 'pay_later', 'deadline_at' => $cutoff->subHours(48)->format('Y-m-d\TH:i:s\Z')]]);
        $prebook($this->prebookRate())->assertJsonPath('payment_options', [['mode' => 'pay_now', 'deadline_at' => null]]);
    }

    public function test_disabled_gate_never_silently_switches_to_pay_now(): void
    {
        config(['deferred_payment.ratehawk_enabled' => false]);
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $orders = DB::table('rt_orders')->count();
        $this->submitDraft($user, $token, $company, $this->freeRate($this->cutoff()))->assertStatus(409)->assertJsonPath('code', 'PAY_LATER_UNAVAILABLE');
        $this->assertSame($orders, DB::table('rt_orders')->count());
        $this->submitDraft($user, $token, $company, $this->freeRate($this->cutoff()), 'on_credit')->assertUnprocessable();
        $this->assertSame([['mode' => 'pay_now', 'deadline_at' => null]],
            $this->payments()->options('ratehawk', RoyalCancellationPolicy::extract($this->freeRate($this->cutoff())), 'USD'));
    }

    public function test_omitted_and_explicit_pay_now_are_the_same_request_and_keep_the_immediate_flow(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $body = $this->draftBody($this->review($user, $company, ['rate' => $this->freeRate($this->cutoff())]));
        $first = $this->submitDraft($user, $token, $company, [], null, 'same-key-for-both-modes', $body)->assertCreated();
        $replay = $this->submitDraft($user, $token, $company, [], null, 'same-key-for-both-modes', $body + ['payment_mode' => 'pay_now']);
        $this->assertSame($first->json('booking_id'), $replay->json('booking_id'));
        $this->submitDraft($user, $token, $company, [], null, 'same-key-for-both-modes', $body + ['payment_mode' => 'pay_later'])->assertStatus(409);
        $booking = $first->json('booking_id');
        $this->assertFalse(DeferredPayments::exists($booking));

        $this->supplier([]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])->assertOk();
        $this->assertSame(44500, (int) $this->wallet($company)->wallet_cents);
        $payment = $this->payments()->project($booking, $user->id);
        $this->assertSame(['pay_now', 'paid', true, true], [$payment['mode'], $payment['status'],
            $payment['documents']['invoice_available'], $payment['documents']['voucher_available']]);
        $this->pay($booking, $token)->assertStatus(409)->assertJsonPath('code', 'BOOKING_NOT_PAYABLE');
        $this->assertSame(44500, (int) $this->wallet($company)->wallet_cents);
    }

    public function test_confirmation_holds_nothing_and_sends_one_deadline_mail_without_documents(): void
    {
        [$booking, $company, $user, $token, $cutoff] = $this->confirmedUnpaid();
        $this->assertNoMoneyMoved($booking, $company);
        $this->assertSame(0, DB::table('rt_b2b_invoice_mail_deliveries')->where('booking_id', $booking)->count());
        $row = $this->deferred($booking);
        $this->assertSame([5500, 'USD', 'unpaid', null], [(int) $row->amount_minor, trim($row->currency), $row->state, $row->review_reason]);
        $this->assertNotNull($row->terms_checked_at);

        $this->process();
        $this->assertCount(1, $this->sentMail);
        $mail = $this->sentMail[0];
        $this->assertSame('agent@example.com', $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString('payment due', $mail->getSubject());
        $this->assertStringContainsString($cutoff->subHours(48)->format('j M Y, H:i').' UTC', $mail->getHtmlBody());
        $this->assertStringContainsString('USD 55.00', $mail->getHtmlBody());
        $this->assertStringNotContainsString('42.00', $mail->getHtmlBody());
        $this->assertCount(0, $mail->getAttachments());

        $status = $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/status")->assertOk();
        $status->assertJson(['status' => 'confirmed', 'payment' => ['mode' => 'pay_later', 'status' => 'unpaid', 'amount_minor' => 5500, 'can_pay' => true,
            'deadline_at' => $cutoff->subHours(48)->format('Y-m-d\TH:i:s\Z'), 'documents' => ['invoice_available' => false, 'voucher_available' => false]]]);
        $this->assertFalse($this->payments()->project($booking, $user->id + 1)['can_pay'], 'Only the creator can pay.');
    }

    public function test_unpaid_documents_loyalty_and_mail_retries_are_blocked_on_every_path(): void
    {
        [$booking, $company, , $token] = $this->confirmedUnpaid();
        foreach (['invoice', 'invoice/download', 'voucher', 'voucher/download'] as $path) {
            $uri = "/api/v1/b2b/bookings/$booking/$path";
            $this->app['auth']->forgetGuards();
            $response = $this->withToken($token)->getJson($uri);
            $this->assertSame(404, $response->status(), $uri);
            $response->assertJsonPath('code', 'DOCUMENT_NOT_AVAILABLE');
        }
        $row = DB::table('rt_bookings')->where('id', $booking)->first();
        foreach ([BookingInvoiceReadService::class, BookingVoucherService::class] as $service) {
            try {
                app($service)->read($row);
                $this->fail($service.' must refuse an unpaid pay later booking.');
            } catch (DeferredPaymentException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
        app(B2BConfirmationInvoice::class)->record(Booking::query()->findOrFail($booking));
        app(B2BConfirmationInvoice::class)->deliver($booking);
        $this->artisan('bookings:deliver-pending-invoices')->assertSuccessful();
        $this->artisan('loyalty:sync')->assertSuccessful();
        $this->assertSame('not_paid', app(B2BLoyaltyService::class)->earn($booking));
        $this->assertSame(0, DB::table('rt_invoices')->where('company_id', $company)->count());
        $this->assertSame([], $this->mailTo('royal@example.test'));
        $this->assertNoMoneyMoved($booking, $company);
    }

    public function test_pay_debits_once_then_releases_documents_loyalty_and_mail_once(): void
    {
        [$booking, $company, $user, $token] = $this->confirmedUnpaid();
        $this->sentMail = [];
        $first = $this->pay($booking, $token, ['amount' => 1, 'amount_minor' => 1, 'currency' => 'EGP'])->assertOk()
            ->assertJsonPath('data.payment.status', 'paid')->assertJsonPath('data.payment.amount_minor', 5500)->assertJsonPath('data.payment.can_pay', false)
            ->assertJsonPath('data.payment.documents', ['invoice_available' => true, 'voucher_available' => true]);
        $replay = $this->pay($booking, $token)->assertOk();
        $this->assertSame($first->json(), $replay->json());

        $this->assertSame(44500, (int) $this->wallet($company)->wallet_cents);
        $this->assertSame(0, (int) $this->wallet($company)->wallet_reserved_cents);
        $entry = DB::table('rt_b2b_finance_entries')->where('company_id', $company)->get();
        $this->assertCount(1, $entry);
        $this->assertSame(["booking:$booking:wallet:capture", 5500, $user->id], [$entry[0]->reference, (int) $entry[0]->amount_cents, (int) $entry[0]->actor_id]);
        $this->assertSame(['captured'], DB::table('rt_financial_reservations')->where('booking_id', $booking)->pluck('state')->all());
        $this->assertSame(1, DB::table('rt_loyalty_entries')->where('dedupe_key', "earn:$booking")->count());

        $withDocuments = array_filter($this->sentMail, fn ($m) => count($m->getAttachments()) === 2);
        $this->assertCount(1, $withDocuments);
        $this->assertSame('sent', DB::table('rt_b2b_invoice_mail_deliveries')->where('booking_id', $booking)->value('state'));
        $sent = count($this->sentMail);
        $this->artisan('bookings:deliver-pending-invoices')->assertSuccessful();
        $this->artisan('loyalty:sync')->assertSuccessful();
        $this->process();
        $this->assertCount($sent, $this->sentMail);
        foreach (['invoice', 'voucher'] as $path) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/$path")->assertOk();
        }
        $paid = app(B2BBookingRefundService::class)->paid(DB::table('rt_bookings')->where('id', $booking)->first());
        $this->assertSame(5500, $paid, 'The existing refund rules must recognise the payment.');
    }

    public function test_insufficient_available_balance_never_touches_held_funds(): void
    {
        [$booking, $company, , $token] = $this->confirmedUnpaid(10000);
        DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->update(['wallet_reserved_cents' => 4501]);
        $this->pay($booking, $token)->assertStatus(422)->assertJsonPath('code', 'INSUFFICIENT_WALLET_BALANCE');
        $this->assertSame([10000, 4501], [(int) $this->wallet($company)->wallet_cents, (int) $this->wallet($company)->wallet_reserved_cents]);
        $this->assertSame('unpaid', $this->deferred($booking)->state);
        $this->assertSame(0, DB::table('rt_financial_reservations')->where('booking_id', $booking)->count());
        DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->update(['wallet_reserved_cents' => 4500]);
        $this->pay($booking, $token)->assertOk();
        $this->assertSame([4500, 4500], [(int) $this->wallet($company)->wallet_cents, (int) $this->wallet($company)->wallet_reserved_cents]);
    }

    public function test_payment_before_at_and_after_the_deadline(): void
    {
        [$booking, $company, $user, $token] = $this->confirmedUnpaid();
        $deadline = DeferredPayments::time($this->deferred($booking)->deadline_at);
        foreach ([$deadline, $deadline->addMicrosecond(), $deadline->addHour()] as $late) {
            $this->setClock($late);
            $this->pay($booking, $token)->assertStatus(409)->assertJsonPath('code', 'PAYMENT_WINDOW_EXPIRED');
            $payment = $this->payments()->project($booking, $user->id);
            $this->assertSame(['expired', false, 'under_verification'], [$payment['status'], $payment['can_pay'], $payment['cancellation_state']]);
        }
        $this->assertNoMoneyMoved($booking, $company);
        $this->setClock($deadline->subMicrosecond());
        $this->pay($booking, $token)->assertOk();
    }

    public function test_pay_is_limited_to_the_creator_in_the_same_company(): void
    {
        [$booking, $company] = $this->confirmedUnpaid();
        [, $colleague] = $this->member($company, 'company_admin');
        [, $stranger] = $this->member($this->company(), 'company_admin');
        $this->pay($booking, $colleague)->assertNotFound();
        $this->pay($booking, $stranger)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->postJson("/api/v1/b2b/bookings/$booking/pay")->assertUnauthorized();
        $this->assertNoMoneyMoved($booking, $company);
    }

    public function test_frozen_terms_cannot_be_edited_reopened_or_deleted(): void
    {
        [$booking, , , $token] = $this->confirmedUnpaid();
        $refused = function (callable $write): void {
            try {
                DB::transaction($write);
                $this->fail('The database must refuse this write.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        };
        $row = DB::table('rt_booking_deferred_payments')->where('booking_id', $booking);
        $refused(fn () => (clone $row)->update(['amount_minor' => 1]));
        $refused(fn () => (clone $row)->update(['deadline_at' => now()->addYear()]));
        $refused(fn () => (clone $row)->delete());
        $this->pay($booking, $token)->assertOk();
        $refused(fn () => (clone $row)->update(['state' => 'unpaid', 'paid_at' => null]));
    }

    public function test_existing_immediate_reserve_refuses_a_pay_later_booking(): void
    {
        [$booking, $company] = $this->confirmedUnpaid();
        try {
            app(B2BWalletReservationService::class)->reserve($booking);
            $this->fail('Pay later must never hold funds.');
        } catch (\LogicException) {
            $this->assertNoMoneyMoved($booking, $company);
        }
    }

    public function test_changed_supplier_deposit_or_terms_block_finish_and_never_fall_back(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $cutoff = $this->cutoff();
        $form = fn (array $option) => fn ($p) => ['status' => 'ok', 'error' => null, 'data' => ['order_id' => random_int(10000000, 99999999),
            'partner_order_id' => $p['partner_order_id'], 'is_gender_specification_required' => false,
            'payment_types' => [$option + ['type' => 'deposit', 'amount' => '42.00', 'currency_code' => 'USD', 'is_need_credit_card_data' => false]]]];
        foreach ([['cancellation_penalties' => $this->penalties($cutoff->subDay())], ['amount' => '43.00']] as $change) {
            $booking = $this->submitDraft($user, $token, $company, $this->freeRate($cutoff))->assertCreated()->json('booking_id');
            $calls = $this->supplier(['form' => $form($change)]);
            $this->app['auth']->forgetGuards();
            $response = $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true]);
            $this->assertSame(409, $response->status(), $response->getContent());
            $this->assertSame(0, $calls->count('finish'));
            $this->assertSame('failed', DB::table('rt_bookings')->where('id', $booking)->value('status'));
            $this->assertSame(['void', 'completed'], [$this->deferred($booking)->state, $this->deferred($booking)->release_state]);
            $this->assertNoMoneyMoved($booking, $company);
        }
    }

    public function test_window_below_one_hour_before_commitment_blocks_the_supplier_call(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $booking = $this->submitDraft($user, $token, $company, $this->freeRate($this->cutoff()))->assertCreated()->json('booking_id');
        $this->setClock(DeferredPayments::time($this->deferred($booking)->deadline_at)->subSeconds(3599));
        $calls = $this->supplier([]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])
            ->assertStatus(409)->assertJsonPath('code', 'PAY_LATER_UNAVAILABLE');
        $this->assertSame([], $calls->calls);
    }

    public function test_worse_confirmed_terms_pause_payment_until_royal_resolves_them(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $cutoff = $this->cutoff();
        $booking = $this->submitDraft($user, $token, $company, $this->freeRate($cutoff))->assertCreated()->json('booking_id');
        $this->supplier(['info' => $this->info($cutoff->subDays(3))]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])->assertOk()->assertJsonPath('status', 'confirmed');
        $this->assertSame('supplier_terms_changed', $this->deferred($booking)->review_reason);
        $this->assertSame([], $this->mailTo('agent@example.com'));
        $this->assertCount(1, $this->mailTo('operations@example.test'));
        $this->pay($booking, $token)->assertStatus(409)->assertJsonPath('code', 'BOOKING_NOT_PAYABLE');
        $this->assertNoMoneyMoved($booking, $company);

        $this->payments()->resumeAfterReview($booking, $user->id, 'Supplier confirmed the accepted terms in writing');
        $this->assertCount(1, $this->mailTo('agent@example.com'));
        $this->assertDatabaseHas('rt_audit_events', ['entity_id' => $booking, 'action' => 'booking.deferred_payment_review_resolved']);
        $this->pay($booking, $token)->assertOk();
    }

    public function test_deadline_cancels_at_the_supplier_without_approval_refund_or_loyalty(): void
    {
        [$booking, $company, $user, $token, $cutoff] = $this->confirmedUnpaid();
        $this->sentMail = [];
        $this->passDeadline($booking, '3 days');
        $calls = $this->supplier(['info' => $this->info($cutoff), 'cancel' => fn () => $this->cancelled()]);
        $this->assertSame(['expired' => 1, 'released' => 1, 'failed' => 0], $this->process());
        $this->process();
        $this->assertSame(1, $calls->count('cancel'));
        $this->assertSame('cancelled', DB::table('rt_bookings')->where('id', $booking)->value('status'));
        $request = DB::table('rt_cancellation_requests')->where('booking_id', $booking)->get();
        $this->assertCount(1, $request);
        $this->assertSame(['payment_deadline', 'cancelled', 'not_applicable'], [$request[0]->source, $request[0]->status, $request[0]->refund_status]);
        $this->assertSame(['expired', 'completed'], [$this->deferred($booking)->state, $this->deferred($booking)->release_state]);
        $this->assertSame('completed', $this->payments()->project($booking, $user->id)['cancellation_state']);
        $this->assertNoMoneyMoved($booking, $company);
        $this->pay($booking, $token)->assertStatus(409)->assertJsonPath('code', 'PAYMENT_WINDOW_EXPIRED');
        $this->travel(3)->minutes();
        app(CancellationActivity::class)->deliverPending(10);
        $this->assertCount(1, $this->mailTo('agent@example.com'));
        $this->assertSame([], $this->mailTo('royal@example.test'), 'No refund review for an unpaid booking.');
    }

    public function test_uncertain_cancellation_is_never_replayed_and_later_evidence_settles_it(): void
    {
        [$booking, $company, $user, $token, $cutoff] = $this->confirmedUnpaid();
        $this->passDeadline($booking);
        $calls = $this->supplier(['info' => $this->info($cutoff), 'cancel' => fn () => new \RuntimeException('timeout')]);
        $this->process();
        for ($i = 0; $i < 3; $i++) {
            $this->dueNow($booking);
            $this->process();
            $this->artisan('royal:reconcile-cancellations');
        }
        $this->assertSame(1, $calls->count('cancel'));
        $this->assertSame('confirmed', DB::table('rt_bookings')->where('id', $booking)->value('status'), 'Actual supplier state is preserved.');
        $this->assertSame('verifying', $this->deferred($booking)->release_state);
        $this->assertSame('under_verification', $this->payments()->project($booking, $user->id)['cancellation_state']);
        $this->pay($booking, $token)->assertStatus(409);

        $this->supplier(['info' => $this->info($cutoff, 'cancelled', '0.00', ['amount_payable' => ['amount' => '0.00', 'currency_code' => 'USD'],
            'amount_refunded' => ['amount' => '42.00', 'currency_code' => 'USD']])]);
        app(BookingCancellationService::class)->reconcile(DB::table('rt_cancellation_requests')->where('booking_id', $booking)->first());
        $this->assertSame('cancelled', DB::table('rt_bookings')->where('id', $booking)->value('status'));
        $this->assertSame('completed', $this->deferred($booking)->release_state);
        $this->assertNoMoneyMoved($booking, $company);
    }

    public function test_refusal_and_missed_safety_window_go_to_review_with_an_operations_alert(): void
    {
        [$refused, $company, , $token, $cutoff] = $this->confirmedUnpaid();
        $this->passDeadline($refused);
        $calls = $this->supplier(['info' => $this->info($cutoff), 'cancel' => fn () => ['status' => 'error', 'error' => 'order_not_cancellable', 'data' => null]]);
        $this->process();
        $request = DB::table('rt_cancellation_requests')->where('booking_id', $refused)->first();
        $this->assertSame(['manual_review', 'not_applicable'], [$request->status, $request->refund_status]);
        $this->assertSame(0, DB::table('rt_cancellation_events')->where('request_id', $request->id)->where('event', 'customer_outcome')->count());
        $this->assertNoMoneyMoved($refused, $company);

        [$missed, , , , $cutoff] = $this->confirmedUnpaid();
        $this->passDeadline($missed);
        $calls = $this->supplier(['info' => $this->info($cutoff, 'completed', '42.00'), 'cancel' => fn () => $this->cancelled('42.00')]);
        $this->process();
        $this->dueNow($missed);
        $this->process();
        $this->assertSame(0, $calls->count('cancel'), 'Never cancel automatically at a supplier charge.');
        $this->assertSame('verifying', $this->deferred($missed)->release_state);
        $this->assertNull(DB::table('rt_cancellation_requests')->where('booking_id', $missed)->value('sent_at'));
        $alerts = DB::table('rt_outbox_events')->where('event_type', 'booking.deferred_alert')->pluck('payload', 'aggregate_id');
        $this->assertStringContainsString('supplier_refused', $alerts[$refused]);
        $this->assertStringContainsString('safety_window_missed', $alerts[$missed]);
        $this->assertCount(2, $this->mailTo('operations@example.test'));

        // Royal cancelled it in the supplier portal: the protected recheck accepts the evidence without a send.
        $this->supplier(['info' => $this->info($cutoff, 'cancelled')]);
        $admin = DB::table('users')->value('id');
        app(BookingCancellationService::class)->recheckCancellation($missed, DB::table('rt_cancellation_requests')->where('booking_id', $missed)->value('id'), $admin);
        $this->assertSame('cancelled', DB::table('rt_bookings')->where('id', $missed)->value('status'));
    }

    public function test_supplier_outage_retries_with_backoff_before_anything_is_sent(): void
    {
        [$booking, , , , $cutoff] = $this->confirmedUnpaid();
        $this->passDeadline($booking);
        $calls = $this->supplier(['info' => fn () => new \RuntimeException('down')]);
        for ($i = 0; $i < 3; $i++) {
            $this->process();
            $this->process();
            $this->assertSame($i + 1, $calls->count('info'), 'Backoff must be respected.');
            $this->dueNow($booking);
        }
        $this->assertSame('dispatch_pending', $this->deferred($booking)->release_state);
        $this->assertDatabaseHas('rt_outbox_events', ['event_key' => "deferred-alert:$booking:supplier_lookup_failed", 'state' => 'sent']);
        $calls = $this->supplier(['info' => $this->info($cutoff), 'cancel' => fn () => $this->cancelled()]);
        $this->process();
        $this->assertSame(1, $calls->count('cancel'));
        $this->assertSame('completed', $this->deferred($booking)->release_state);
    }

    public function test_confirmation_arriving_after_the_deadline_is_kept_and_then_cancelled(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $cutoff = $this->cutoff();
        $booking = $this->submitDraft($user, $token, $company, $this->freeRate($cutoff))->assertCreated()->json('booking_id');
        $this->supplier(['status' => fn () => ['status' => 'processing', 'error' => null, 'data' => null]]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])->assertOk()->assertJsonPath('confirmation_state', 'processing');
        $this->passDeadline($booking);
        $this->process();
        $this->assertSame(['expired', 'awaiting_confirmation'], [$this->deferred($booking)->state, $this->deferred($booking)->release_state]);
        $this->assertSame('draft', DB::table('rt_bookings')->where('id', $booking)->value('status'), 'No fabricated failure.');

        $calls = $this->supplier(['info' => $this->info($cutoff), 'cancel' => fn () => $this->cancelled()]);
        $this->travel(5)->seconds();
        app(RateHawkBookingOrchestrator::class)->reconcile($booking);
        $this->assertNotNull(DB::table('rt_bookings')->where('id', $booking)->value('confirmed_at'), 'Late confirmation evidence is preserved.');
        $this->assertSame(1, $calls->count('cancel'));
        $this->assertSame('cancelled', DB::table('rt_bookings')->where('id', $booking)->value('status'));
        $this->assertSame([], array_filter($this->mailTo('agent@example.com'), fn ($s) => str_contains($s, 'payment due')));
        $this->assertNoMoneyMoved($booking, $company);
    }

    public function test_unknown_after_finish_keeps_expiry_open_until_definitive_failure(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $booking = $this->submitDraft($user, $token, $company, $this->freeRate($this->cutoff()))->assertCreated()->json('booking_id');
        $this->supplier(['status' => fn () => ['status' => 'error', 'error' => 'unknown', 'data' => null]]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true]);
        $this->passDeadline($booking);
        $this->process();
        $this->assertSame(['expired', 'awaiting_confirmation'], [$this->deferred($booking)->state, $this->deferred($booking)->release_state]);
        $this->assertNotSame('failed', DB::table('rt_bookings')->where('id', $booking)->value('status'));
        $this->assertDatabaseHas('rt_outbox_events', ['event_key' => "deferred-alert:$booking:confirmation_uncertain", 'state' => 'sent']);

        $this->supplier(['status' => fn () => ['status' => 'error', 'error' => 'soldout']]);
        $this->travel(5)->seconds();
        app(RateHawkBookingOrchestrator::class)->reconcile($booking);
        $this->assertSame(['expired', 'completed'], [$this->deferred($booking)->state, $this->deferred($booking)->release_state]);
        $this->assertNoMoneyMoved($booking, $company);
    }

    public function test_definitive_supplier_failure_closes_unpaid_booking(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $booking = $this->submitDraft($user, $token, $company, $this->freeRate($this->cutoff()))->assertCreated()->json('booking_id');
        $this->supplier(['finish' => fn () => ['status' => 'error', 'error' => 'rate_not_found']]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])
            ->assertOk()->assertJsonPath('status', 'failed');
        $this->assertSame(['void', 'completed'], [$this->deferred($booking)->state, $this->deferred($booking)->release_state]);
        $this->assertNoMoneyMoved($booking, $company);
    }

    public function test_expiry_before_any_supplier_submission_leaves_no_commitment(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $booking = $this->submitDraft($user, $token, $company, $this->freeRate($this->cutoff()))->assertCreated()->json('booking_id');
        $this->passDeadline($booking);
        $calls = $this->supplier([]);
        $this->process();
        $this->assertSame('failed', DB::table('rt_bookings')->where('id', $booking)->value('status'));
        $this->assertSame('completed', $this->deferred($booking)->release_state);
        $this->assertSame([], $calls->calls);
    }

    public function test_customer_cancellation_closes_payment_and_creates_no_refund(): void
    {
        [$booking, $company, $user, $token, $cutoff] = $this->confirmedUnpaid();
        $calls = $this->supplier(['info' => $this->info($cutoff), 'cancel' => fn () => ['status' => 'processing']]);
        $service = app(BookingCancellationService::class);
        $preview = $service->refreshPreview($booking);
        $this->assertSame([0, 0, true], [$preview['paid_cents'], $preview['estimated_refund_cents'], $preview['can_request_cancellation']]);
        $service->submit($booking, $user->id, 'website', ['reason' => 'Plans changed', 'preview_token' => $preview['preview_token'], 'accept_cancellation_terms' => true]);
        $this->assertSame(['void', 'requested'], [$this->deferred($booking)->state, $this->deferred($booking)->release_state]);
        $this->pay($booking, $token)->assertStatus(409)->assertJsonPath('code', 'BOOKING_NOT_PAYABLE');
        $service->confirm(DB::table('rt_cancellation_requests')->where('booking_id', $booking)->value('id'), $this->cancelled()['data']);
        $this->assertSame('completed', $this->deferred($booking)->release_state);
        $this->assertSame('not_applicable', DB::table('rt_cancellation_requests')->where('booking_id', $booking)->value('refund_status'));
        $this->assertNoMoneyMoved($booking, $company);
        $this->assertSame(1, $calls->count('cancel'));
    }

    public function test_paid_deferred_booking_keeps_the_existing_automatic_refund(): void
    {
        [$booking, $company, $user, $token, $cutoff] = $this->confirmedUnpaid();
        $this->pay($booking, $token)->assertOk();
        $this->supplier(['info' => $this->info($cutoff), 'cancel' => fn () => $this->cancelled()]);
        $service = app(BookingCancellationService::class);
        $preview = $service->refreshPreview($booking);
        $this->assertSame(5500, $preview['paid_cents']);
        $service->submit($booking, $user->id, 'website', ['reason' => 'Plans changed', 'preview_token' => $preview['preview_token'], 'accept_cancellation_terms' => true]);
        $this->assertSame('completed', DB::table('rt_cancellation_requests')->where('booking_id', $booking)->value('refund_status'));
        $this->assertSame(50000, (int) $this->wallet($company)->wallet_cents);
        $this->assertSame('void', DB::table('rt_loyalty_booking_awards')->where('booking_id', $booking)->value('state'));
        $this->assertSame('paid', $this->deferred($booking)->state);
    }

    public function test_gates_off_still_settle_existing_obligations(): void
    {
        [$paying, , , $token] = $this->confirmedUnpaid();
        [$expiring, , , , $cutoff] = $this->confirmedUnpaid();
        config(['deferred_payment.ratehawk_enabled' => false, 'deferred_payment.offline_enabled' => false]);
        $this->pay($paying, $token)->assertOk();
        $this->passDeadline($expiring);
        $this->supplier(['info' => $this->info($cutoff), 'cancel' => fn () => $this->cancelled()]);
        $this->artisan('bookings:process-deferred-payments')->assertSuccessful();
        $this->assertSame('cancelled', DB::table('rt_bookings')->where('id', $expiring)->value('status'));
    }

    public function test_missing_operations_mailbox_is_visible_and_recovers(): void
    {
        config(['offline.operations_mailbox' => null]);
        [$booking, , , , $cutoff] = $this->confirmedUnpaid();
        $this->passDeadline($booking);
        $this->supplier(['info' => $this->info($cutoff, 'completed', '42.00')]);
        $this->artisan('bookings:process-deferred-payments')->expectsOutputToContain('not configured')->assertSuccessful();
        $event = DB::table('rt_outbox_events')->where('aggregate_id', $booking)->where('event_type', 'booking.deferred_alert')->first();
        $this->assertSame('configuration_missing', $event->state);
        config(['offline.operations_mailbox' => 'operations@example.test']);
        $this->travel(6)->minutes();
        app(DeferredPaymentOutbox::class)->deliverPending(10);
        $this->assertSame('sent', DB::table('rt_outbox_events')->where('id', $event->id)->value('state'));
        $body = end($this->sentMail)->getTextBody();
        $this->assertStringNotContainsString('42', preg_replace('/Booking: \S+|Review: \S+|deadline: \S+/', '', $body));
        $this->assertStringNotContainsString('agent@example.com', $body);
    }

    public function test_stale_delivery_claim_waits_for_a_verified_manual_retry(): void
    {
        [$booking] = $this->confirmedUnpaid();
        $event = DB::table('rt_outbox_events')->where('event_key', "confirmed-unpaid:$booking")->first();
        $this->assertSame('sent', $event->state);
        DB::table('rt_outbox_events')->where('id', $event->id)->update(['state' => 'sending', 'claimed_at' => now()->subHour()]);
        $this->sentMail = [];
        $this->process();
        $this->assertSame('review', DB::table('rt_outbox_events')->where('id', $event->id)->value('state'));
        $this->assertSame([], $this->sentMail);
        $this->artisan("bookings:process-deferred-payments --retry={$event->id}")->assertFailed();
        $this->artisan("bookings:process-deferred-payments --retry={$event->id} --verified-not-delivered")->assertSuccessful();
        $this->assertCount(1, $this->sentMail);
    }

    public function test_bank_topup_cannot_target_a_pay_later_booking(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $booking = $this->submitDraft($user, $token, $company, $this->freeRate($this->cutoff()))->assertCreated()->json('booking_id');
        config(['bank_topup.enabled' => true]);
        $bank = DB::table('rt_bank_accounts')->insertGetId(['bank_name' => 'Synthetic', 'account_name' => 'Synthetic', 'account_number' => 'TEST-1',
            'iban' => 'TEST', 'currency' => 'USD', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        try {
            app(BankTopupService::class)->instructions($company, $user->id, ['bank_account_id' => $bank, 'request_key' => 'pay-later-topup', 'amount_cents' => 5500, 'booking_id' => $booking]);
            $this->fail('Expected a refusal.');
        } catch (HttpException $e) {
            $this->assertSame([409, 'Pay later bookings are paid from the wallet. Top up without a booking.'], [$e->getStatusCode(), $e->getMessage()]);
        }
    }

    public function test_admin_pages_show_exposure_and_protected_actions(): void
    {
        [$booking] = $this->confirmedUnpaid();
        $this->get('/admin/deferred-payments')->assertForbidden();
        $admin = User::factory()->create();
        DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rt_user_roles')->insert(['user_id' => $admin->id, 'role_id' => DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id')]);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($admin)->withSession(['auth_portal' => 'admin'])->get('/admin/deferred-payments')
            ->assertOk()->assertSee('Unpaid exposure')->assertSee('USD 55.00');
        config(['offline.operations_mailbox' => null]);
        $this->get('/admin/deferred-payments?view=attention')->assertOk()->assertSee('recipient is not configured');
        $this->get("/admin/account-review/bookings/$booking")->assertOk()->assertSee('Pay later');
    }
}
