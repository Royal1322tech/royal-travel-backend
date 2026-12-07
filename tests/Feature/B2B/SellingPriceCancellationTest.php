<?php

namespace Tests\Feature\B2B;

use App\Models\User;
use App\Services\Bookings\BookingCancellationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

/**
 * 2026-12-07 rules: the agency wallet is charged the final customer selling price; a verified free
 * cancellation refunds the full capture automatically; customers get one outcome email; Royal is
 * notified (and reminded) when a request needs action. Agency $50.00, selling $70.00, supplier $42.00.
 */
final class SellingPriceCancellationTest extends TestCase
{
    use DatabaseTransactions, B2BBookingApiFixtures;

    private const AGENCY = '50.00';
    private const SELL = '70.00';

    private array $policy;
    private array $cancelReply = ['status' => 'processing'];
    private array $order = [];
    private int $cancels = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        config(['mail.default' => 'array', 'mail.from.address' => 'test@example.test', 'booking_mail.royal_inbox' => 'accounting@example.test']);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00 UTC'));
        DB::table('rt_loyalty_rules')->whereNull('company_id')->where('currency', 'USD')
            ->update(['effective_from' => now()->subDay()]);
        $deadline = now()->addHours(49)->toIso8601String();
        $this->policy = $this->terms($deadline);
        Http::preventStrayRequests();
        Http::fake([
            '*/hotel/order/info/' => fn ($request) => Http::response(['status' => 'ok', 'data' => ['orders' => [[
                'partner_data' => ['order_id' => $request['search']['partner_order_ids'][0]],
                'cancellation_info' => $this->policy,
            ] + $this->order]]]),
            '*/hotel/order/cancel/' => function () {
                $this->cancels++;

                return Http::response($this->cancelReply);
            },
        ]);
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

    /** Draft through the real API with agency $50 / selling $70, then confirm with the sandbox supplier mock. */
    private function booking(?callable $beforeConfirm = null): array
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $this->supplierId();
        $review = $this->review($user, $company, ['price' => [
            'verified' => true, 'selling_price' => self::SELL, 'agency_purchase_price' => self::AGENCY, 'currency' => 'USD', 'price_on_request' => false,
        ]]);
        $id = (string) $this->withToken($token)->withHeader('Idempotency-Key', 'draft-' . Str::random(20))
            ->postJson('/api/v1/b2b/bookings/draft', $this->draftBody($review))->assertCreated()->json('booking_id');
        $this->assertDeferredConstraintsHold();
        $this->app['auth']->forgetGuards();
        if ($beforeConfirm) {
            $beforeConfirm($id, $company, $token);
        }
        $ok = ['status' => 'ok', 'error' => null, 'data' => null];
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [$ok], 'status' => [$ok]]);
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$id/confirm", ['accept_price' => true])->assertOk()->assertJsonPath('status', 'confirmed');
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance(\App\Services\Suppliers\RateHawk\RateHawkClient::class);

        return [$id, $company, $user, $token];
    }

    private function cancel(string $id, string $token, array $extras = [])
    {
        $quote = $this->withToken($token)->postJson("/api/v1/b2b/bookings/$id/cancellation-preview")->assertOk()->json('data');

        return $this->postJson("/api/v1/b2b/bookings/$id/cancel", [
            'reason' => 'Guest cancelled', 'preview_token' => $quote['preview_token'], 'accept_cancellation_terms' => true,
        ] + $extras);
    }

    private function reconcile(int $minutes = 3): void
    {
        $this->travel($minutes)->minutes();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
    }

    /** @return \Illuminate\Support\Collection<int, \Symfony\Component\Mime\Email> */
    private function mails(string $prefix)
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($mail) => $mail->getOriginalMessage())
            ->filter(fn ($message) => str_starts_with($message->getSubject(), $prefix))->values();
    }

    private function royalAdmin(): User
    {
        $admin = User::factory()->create();
        DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true]);
        DB::table('rt_user_roles')->insert(['user_id' => $admin->id,
            'role_id' => DB::table('rt_roles')->where('code', 'super_admin')->where('portal', 'admin')->value('id')]);

        return $admin;
    }

    public function test_wallet_invoice_and_confirmation_email_use_the_70_selling_price(): void
    {
        [$id, $company, , $token] = $this->booking(function ($id, $company, $token) {
            $wallet = fn () => DB::table('rt_b2b_finance_accounts')->where('company_id', $company);
            $wallet()->update(['wallet_cents' => 6999]);
            $this->withToken($token)->postJson("/api/v1/b2b/bookings/$id/confirm", ['accept_price' => true])
                ->assertUnprocessable()->assertJsonValidationErrors('wallet');
            $this->assertSame(0, (int) $wallet()->value('wallet_reserved_cents'));
            $this->assertNull($this->attemptState($id));
            $wallet()->update(['wallet_cents' => 50000]);
            app(\App\Services\Hotels\RateHawkBookingOrchestrator::class)->prepare($id);
            $this->assertSame(7000, (int) $wallet()->value('wallet_reserved_cents'));
        });

        $this->assertSame(50000 - 7000, (int) $this->wallet($company)->wallet_cents);
        $this->assertSame(7000, (int) DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:capture")->value('amount_cents'));
        $this->assertSame(0, bccomp((string) DB::table('rt_bookings')->where('id', $id)->value('approved_total'), self::SELL, 2));
        $approved = DB::table('rt_booking_price_snapshots')->where('booking_id', $id)->whereNotNull('approved_at')->orderBy('version')->first();
        // Internal pricing records are preserved: supplier 42.00 + Royal 8.00 = agency 50.00; company markup 20.00.
        $this->assertSame(['42.000000', '8.000000', '20.000000', '70.000000'],
            [$approved->supplier_cost, $approved->admin_markup, $approved->company_markup, $approved->customer_total]);
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/$id/invoice")->assertOk()->assertJsonPath('data.total', self::SELL);

        $confirmation = $this->mails('')->first(fn ($message) => $message->getTo()[0]->getAddress() === 'agent@example.com');
        $this->assertNotNull($confirmation);
        $this->assertStringContainsString('70.00', $confirmation->getHtmlBody());
        foreach (['50.00', '42.00', '8.00'] as $private) {
            $this->assertStringNotContainsString($private, $confirmation->getHtmlBody());
        }
        $this->assertCount(2, $confirmation->getAttachments());
        $this->assertDatabaseHas('rt_financial_reservations', ['booking_id' => $id, 'state' => 'captured', 'amount' => 70]);
        $this->assertDatabaseHas('rt_loyalty_booking_awards', ['booking_id' => $id, 'booking_total' => 50, 'points' => 2]);
        // Royal's internal statement still states the agency purchase price.
        $internal = $this->mails('Royal internal booking statement')->first();
        $this->assertStringContainsString('USD 50.00', $internal->getTextBody());
    }

    public function test_free_cancellation_automatically_refunds_70_and_sends_one_outcome_email(): void
    {
        [$id, $company, , $token] = $this->booking();
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('0.00'), 'amount_refunded' => $this->money('42.00')]];
        $this->cancel($id, $token)->assertAccepted()->assertJsonPath('data.refund_status', 'completed')
            ->assertJsonPath('data.settled_refund_cents', 7000)->assertJsonPath('data.next_action', null);

        $this->assertSame(50000, (int) $this->wallet($company)->wallet_cents);
        $this->assertSame(7000, (int) DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:refund")->value('amount_cents'));
        $this->reconcile();
        $this->reconcile();
        $outcome = $this->mails('Royal Vacation |');
        $this->assertCount(1, $outcome);
        $this->assertSame('Royal Vacation | Booking cancelled | ' . DB::table('rt_bookings')->where('id', $id)->value('booking_no'), $outcome[0]->getSubject());
        $body = $outcome[0]->getHtmlBody();
        $this->assertStringContainsString('Booking total</dt><dd>USD 70.00', $body);
        $this->assertStringNotContainsString('Refund amount', $body);
        foreach (['50.00', '42.00', 'agency', 'commission', 'markup'] as $private) {
            $this->assertStringNotContainsString($private, strtolower($body));
        }
        $this->assertCount(0, $this->mails('Royal internal |'));
    }

    public function test_supplier_pending_then_timeout_needs_manual_review_and_notifies_royal(): void
    {
        [$id, $company, , $token] = $this->booking();
        $balance = $this->wallet($company)->wallet_cents;
        $this->cancel($id, $token)->assertAccepted()->assertJsonPath('data.status', 'pending_supplier');
        $this->order = ['status' => 'completed'];
        $this->reconcile();
        $this->assertDatabaseHas('rt_cancellation_requests', ['booking_id' => $id, 'status' => 'pending_supplier']);
        $this->reconcile(16);
        $this->assertDatabaseHas('rt_cancellation_requests', ['booking_id' => $id, 'status' => 'manual_review']);
        $this->assertDatabaseHas('rt_bookings', ['id' => $id, 'status' => 'confirmed']);
        $this->reconcile();
        $this->assertCount(0, $this->mails('Royal Vacation |'), 'no customer email while unresolved');
        $internal = $this->mails('Royal internal | Supplier cancellation result needs review');
        $this->assertCount(1, $internal);
        $this->assertSame('accounting@example.test', $internal[0]->getTo()[0]->getAddress());
        $this->assertSame($balance, $this->wallet($company)->wallet_cents);
    }

    public function test_pending_admin_requests_are_visible_and_reminded_daily(): void
    {
        [$id, , , $token] = $this->booking();
        $this->policy = $this->terms(now()->subHour()->toIso8601String(), '70.00');
        $this->cancel($id, $token, ['accept_non_refundable' => true])->assertAccepted()->assertJsonPath('data.status', 'pending_admin');
        $this->reconcile();
        $this->assertCount(1, $this->mails('Royal internal | Cancellation awaiting Royal approval'));

        $admin = $this->royalAdmin();
        $this->withoutVite()->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->withSession(['auth_portal' => 'admin'])->actingAs($admin, 'web')->get(route('admin.dashboard'))->assertOk()
            ->assertSeeInOrder(['Cancellations awaiting Royal action', '1']);
        $this->get(route('admin.account-review.index', ['cancellation_status' => 'pending_admin']))->assertOk()
            ->assertSee(DB::table('rt_bookings')->where('id', $id)->value('booking_no'));

        $this->reconcile(60 * 25);
        $this->reconcile(60);
        $this->assertCount(1, $this->mails('Royal internal | Reminder: Cancellation awaiting Royal approval'));
        $this->reconcile(60 * 24);
        $this->reconcile(); // queued reminders are delivered on the next run
        $this->assertCount(2, $this->mails('Royal internal | Reminder:'));
        $this->assertCount(0, $this->mails('Royal Vacation |'));
    }

    public function test_refund_failure_is_recovered_once_with_a_single_outcome_email(): void
    {
        [$id, $company, $user, $token] = $this->booking();
        DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->update(['currency' => 'EGP']);
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('0.00'), 'amount_refunded' => $this->money('42.00')]];
        $this->cancel($id, $token)->assertAccepted()->assertJsonPath('data.refund_status', 'failed')
            ->assertJsonPath('data.next_action', 'royal_refund_recovery');
        $this->reconcile();
        $this->assertCount(0, $this->mails('Royal Vacation |'), 'no success email before settlement');
        $this->assertCount(1, $this->mails('Royal internal | Cancellation refund failed and needs recovery'));

        DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->update(['currency' => 'USD']);
        $service = app(BookingCancellationService::class);
        $request = $service->latest($id)['id'];
        $service->decideRefund($id, $request, $user->id, 'retry', null, 'Wallet currency corrected');
        $this->reconcile();
        $this->reconcile();
        $this->assertSame('completed', $service->latest($id)['refund_status']);
        $this->assertSame(50000, (int) $this->wallet($company)->wallet_cents);
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$id:wallet:refund")->count());
        $this->assertCount(1, $this->mails('Royal Vacation | Booking cancelled'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unexpectedSupplierAmounts')]
    public function test_unexpected_supplier_amounts_require_finance_review(string $refund, string $charge, string $currency): void
    {
        [$id, $company, , $token] = $this->booking();
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money($charge),
            'amount_refunded' => ['amount' => $refund, 'currency_code' => $currency]]];
        $this->cancel($id, $token)->assertAccepted()->assertJsonPath('data.refund_status', 'pending_review')
            ->assertJsonPath('data.approved_refund_cents', null)->assertJsonPath('data.next_action', 'royal_refund_review');
        $this->reconcile();
        $this->assertSame(43000, (int) $this->wallet($company)->wallet_cents);
        $this->assertDatabaseMissing('rt_b2b_finance_entries', ['reference' => "booking:$id:wallet:refund"]);
        $this->assertCount(0, $this->mails('Royal Vacation |'));
    }

    public static function unexpectedSupplierAmounts(): array
    {
        return [
            'one cent short' => ['41.99', '0.00', 'USD'],
            'customer total instead of supplier cost' => ['70.00', '0.00', 'USD'],
            'unexpected charge' => ['42.00', '1.00', 'USD'],
            'currency mismatch' => ['42.00', '0.00', 'EUR'],
        ];
    }

    public function test_reconciliation_of_an_existing_request_requires_finance_review(): void
    {
        [$id, $company, , $token] = $this->booking();
        $request = $this->cancel($id, $token)->assertAccepted()->assertJsonPath('data.status', 'pending_supplier')->json('data.id');
        DB::table('rt_cancellation_requests')->where('id', $request)->update(['workflow_version' => 2]);
        $this->order = ['status' => 'cancelled', 'amount_payable' => $this->money('0.00'), 'amount_refunded' => $this->money('42.00')];
        $this->reconcile();
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'refund_status' => 'pending_review', 'refund_approved_at' => null]);
        $this->assertDatabaseMissing('rt_b2b_finance_entries', ['reference' => "booking:$id:wallet:refund"]);
        $this->assertSame(43000, (int) $this->wallet($company)->wallet_cents);
    }

    public function test_finance_permission_and_capture_cap_precede_a_partial_wallet_credit(): void
    {
        [$id, $company, $user, $token] = $this->booking();
        $this->policy = $this->terms(now()->subHour()->toIso8601String(), '20.00');
        $request = $this->cancel($id, $token)->assertAccepted()->assertJsonPath('data.type', 'partial_refund')->json('data.id');
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('20.00'), 'amount_refunded' => $this->money('22.00')]];
        $admin = $this->royalAdmin();
        $this->withoutToken()->withSession(['auth_portal' => 'admin'])->actingAs($admin, 'web')
            ->post(route('admin.bookings.cancellation.decide', [$id, $request]), ['action' => 'approve'])->assertRedirect();
        $url = route('admin.bookings.cancellation.refund', [$id, $request]);
        $this->actingAs($user, 'web')->post($url, ['action' => 'approve_partial', 'amount_cents' => 1500])->assertForbidden();
        $this->actingAs($admin, 'web')->post($url, ['action' => 'adjust', 'reason' => 'Above capture', 'amount_cents' => 7001])->assertUnprocessable();
        $this->assertSame(43000, (int) $this->wallet($company)->wallet_cents);
        $this->post($url, ['action' => 'approve_partial', 'amount_cents' => 1500])->assertRedirect();
        $this->assertDatabaseHas('rt_cancellation_requests', ['id' => $request, 'refund_status' => 'partial_approved', 'refund_approved_by' => $admin->id]);
        $this->reconcile();
        $this->reconcile();
        $this->assertSame(44500, (int) $this->wallet($company)->wallet_cents);
        $this->assertDatabaseHas('rt_b2b_finance_entries', ['reference' => "booking:$id:wallet:refund", 'amount_cents' => 1500, 'actor_id' => $admin->id]);
        $this->assertCount(1, $this->mails('Royal Vacation | Booking cancelled |'));
    }

    public function test_drafts_created_before_the_change_keep_their_agency_price_capture_and_refund_is_capped(): void
    {
        // Rebuild the pre-2026-12-07 shape: approved total and approved snapshot = agency price, latest = selling.
        [$id, $company, , $token] = $this->booking(function (string $id): void {
            $now = now();
            $approver = DB::table('rt_booking_price_snapshots')->where('booking_id', $id)->whereNotNull('approved_by')->value('approved_by');
            foreach ([[3, '50.00', null, true], [4, '70.00', '20.00', false]] as [$version, $total, $company, $approved]) {
                DB::table('rt_booking_price_snapshots')->insert(['id' => (string) Str::uuid(), 'booking_id' => $id, 'version' => $version,
                    'currency' => 'USD', 'supplier_cost' => '42.00', 'admin_markup' => '8.00', 'company_markup' => $company,
                    'discount_amount' => 0, 'fee_amount' => 0, 'tax_amount' => 0, 'customer_total' => $total,
                    'approved_by' => $approved ? $approver : null, 'approved_at' => $approved ? $now : null, 'created_at' => $now]);
            }
            DB::table('rt_bookings')->where('id', $id)->update(['approved_total' => '50.00', 'selling_price_wallet' => null]);
            $this->assertDeferredConstraintsHold();
        });
        $this->assertSame(50000 - 5000, (int) $this->wallet($company)->wallet_cents, 'historical drafts are never repriced');

        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('0.00'), 'amount_refunded' => $this->money('42.00')]];
        $request = $this->cancel($id, $token)->assertAccepted()->assertJsonPath('data.refund_status', 'pending_review')
            ->assertJsonPath('data.settled_refund_cents', null)->json('data.id');
        $this->reconcile();
        $this->assertSame(45000, (int) $this->wallet($company)->wallet_cents);
        $this->assertCount(0, $this->mails('Royal Vacation |'));
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/$id/invoice")->assertOk()->assertJsonPath('data.total', self::SELL);
        $service = app(BookingCancellationService::class);
        $service->decideRefund($id, $request, $this->royalAdmin()->id, 'approve_full', null, 'Historical capture verified');
        $service->settle($request);
        $this->assertSame(5000, (int) $service->latest($id)['settled_refund_cents']);
        $this->assertSame(50000, (int) $this->wallet($company)->wallet_cents);
        $this->reconcile();
        $outcome = $this->mails('Royal Vacation |');
        $this->assertCount(1, $outcome);
        $this->assertStringNotContainsString('Refund amount', $outcome[0]->getHtmlBody());
        $this->assertStringNotContainsString('50.00', $outcome[0]->getHtmlBody());
    }
}
