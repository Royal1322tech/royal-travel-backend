<?php

namespace Tests\Feature\B2B;

use App\Services\Bookings\BookingCancellationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

/**
 * The customer "Booking cancelled" email states the cancellation type and, for free cancellation only,
 * the Royal deadline as a readable date. RateHawk is faked and mail is captured by the array transport.
 */
final class CancellationEmailTypeTest extends TestCase
{
    use DatabaseTransactions, B2BBookingApiFixtures;

    private array $policy;
    private array $cancelReply = ['status' => 'processing'];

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
            '*/hotel/order/info/' => fn ($request) => Http::response(['status' => 'ok', 'data' => ['orders' => [[
                'partner_data' => ['order_id' => $request['search']['partner_order_ids'][0]],
                'cancellation_info' => $this->policy,
            ]]]]),
            '*/hotel/order/cancel/' => fn () => Http::response($this->cancelReply),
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

    private function cancel(string $id, string $token, array $extras = []): string
    {
        $quote = $this->withToken($token)->postJson("/api/v1/b2b/bookings/$id/cancellation-preview")->assertOk()->json('data');

        return $this->postJson("/api/v1/b2b/bookings/$id/cancel", [
            'reason' => 'Test cancellation', 'preview_token' => $quote['preview_token'], 'accept_cancellation_terms' => true,
        ] + $extras)->assertAccepted()->json('data.id');
    }

    /** Delivers queued mail and returns the single customer outcome email body. */
    private function customerEmail(string $subjectLabel): string
    {
        $this->travel(3)->minutes();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();
        $customer = Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($mail) => $mail->getOriginalMessage())
            ->filter(fn ($message) => str_starts_with($message->getSubject(), 'Royal Vacation | ' . $subjectLabel . ' |'));
        $this->assertCount(1, $customer, 'exactly one customer outcome email');
        $this->assertSame('agent@example.com', $customer->first()->getTo()[0]->getAddress());

        $message = $customer->first();
        $this->assertCount(1, $message->getAttachments());
        $logo = $message->getAttachments()[0];
        $this->assertSame('inline', $logo->getDisposition());
        $this->assertSame(file_get_contents(resource_path('images/branding/royal-vacation-logo.jpeg')), $logo->getBody());
        $this->assertStringContainsString('cid:' . $logo->getContentId(), $message->getHtmlBody());

        return (string) $message->getHtmlBody();
    }

    /** No raw ISO date, no "(UTC)", no supplier money, agency price, markup or refund line in the customer email. */
    private function assertNoInternalData(string $body, array $supplierAmounts = []): void
    {
        $this->assertDoesNotMatchRegularExpression('/\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $body, 'no raw ISO timestamp');
        $this->assertStringNotContainsString('(UTC)', $body);
        $this->assertStringNotContainsString('Royal cancellation deadline', $body);
        $this->assertStringNotContainsString('Refund amount', $body);
        $this->assertStringNotContainsString('Cancellation charge</dt>', $body);
        $lower = strtolower($body);
        foreach (['supplier', 'agency', 'markup', 'commission', 'wallet', '42.00', '46.20', ...$supplierAmounts] as $private) {
            $this->assertStringNotContainsString(strtolower($private), $lower, $private);
        }
        // Existing rows stay as they are.
        $this->assertStringContainsString('<dt>Cancellation status</dt><dd>cancelled</dd>', $body);
        $this->assertStringContainsString('Booking total</dt><dd>USD 55.00', $body);
    }

    public function test_free_cancellation_states_free_of_charge_with_readable_royal_deadline(): void
    {
        [$id, , , $token] = $this->confirmedBooking();
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('0.00'), 'amount_refunded' => $this->money('42.00')]];
        $request = $this->cancel($id, $token);
        $this->assertSame('completed', app(BookingCancellationService::class)->latest($id)['refund_status']);
        $snapshot = json_decode(DB::table('rt_cancellation_requests')->where('id', $request)->value('royal_policy_snapshot'), true);
        $this->assertSame('free_cancellation', $snapshot['type']);
        // Royal deadline = supplier deadline (+49 h) - 48 h.
        $this->assertSame('2026-12-06', substr($snapshot['free_cancellation_until'], 0, 10));

        $body = $this->customerEmail('Booking cancelled');
        $this->assertStringContainsString('<strong>Cancelled free of charge</strong>', $body);
        $this->assertStringContainsString('<dt>Free cancellation until</dt><dd>6 Dec 2026</dd>', $body);
        $this->assertNoInternalData($body);
    }

    public function test_non_refundable_states_no_refund_without_a_date(): void
    {
        [$id, , $user, $token] = $this->confirmedBooking();
        $this->policy = $this->terms(now()->subHour()->toIso8601String(), '42.00');
        $request = $this->cancel($id, $token, ['accept_non_refundable' => true]);
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('42.00'), 'amount_refunded' => $this->money('0.00')]];
        app(BookingCancellationService::class)->decideCancellation($id, $request, $user->id, true, null);
        $this->assertSame('not_required', app(BookingCancellationService::class)->latest($id)['refund_status']);

        $body = $this->customerEmail('Booking cancelled - no refund');
        $this->assertStringContainsString('<strong>Non-refundable, no refund</strong>', $body);
        $this->assertStringNotContainsString('Free cancellation until', $body);
        $this->assertStringNotContainsString('free of charge', $body);
        $this->assertNoInternalData($body);
    }

    public function test_partial_refund_states_charges_applied_without_a_date(): void
    {
        [$id, , $user, $token] = $this->confirmedBooking();
        $this->policy = $this->terms(now()->subHour()->toIso8601String(), '20.00');
        $request = $this->cancel($id, $token);
        $service = app(BookingCancellationService::class);
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('20.00'), 'amount_refunded' => $this->money('22.00')]];
        $service->decideCancellation($id, $request, $user->id, true, null);
        $service->decideRefund($id, $request, $user->id, 'adjust', 1500, 'Approved eligible amount');
        $service->settle($request);
        $this->assertSame('completed', $service->latest($id)['refund_status']);
        $this->assertSame('partial_refund', json_decode(DB::table('rt_cancellation_requests')->where('id', $request)->value('royal_policy_snapshot'), true)['type']);

        $body = $this->customerEmail('Booking cancelled');
        $this->assertStringContainsString('<strong>Cancellation charges applied</strong>', $body);
        $this->assertStringNotContainsString('Free cancellation until', $body);
        $this->assertNoInternalData($body, ['20.00', '22.00', '15.00']);
    }

    /** @return array<string, array{0: array}> */
    public static function unclearPolicies(): array
    {
        return [
            'not verified' => [['verified' => false]],
            'conditional' => [['type' => 'conditional']],
            'missing type' => [['type' => null]],
        ];
    }

    /** @dataProvider unclearPolicies */
    public function test_unverified_or_unclear_policy_asks_to_contact_royal(array $override): void
    {
        [$id, , , $token] = $this->confirmedBooking();
        $this->cancelReply = ['status' => 'ok', 'data' => ['amount_payable' => $this->money('0.00'), 'amount_refunded' => $this->money('42.00')]];
        $request = $this->cancel($id, $token);
        // The outcome email is rendered at delivery time from the stored policy; simulate an unclear policy.
        $row = DB::table('rt_cancellation_requests')->where('id', $request);
        $snapshot = array_merge(json_decode($row->value('royal_policy_snapshot'), true), $override);
        (clone $row)->update(['royal_policy_snapshot' => json_encode($snapshot)]);

        $body = $this->customerEmail('Booking cancelled');
        $this->assertStringContainsString('<strong>Contact Royal Vacation for details.</strong>', $body);
        $this->assertStringNotContainsString('free of charge', $body);
        $this->assertStringNotContainsString('Free cancellation until', $body);
        $this->assertNoInternalData($body);
    }
}
