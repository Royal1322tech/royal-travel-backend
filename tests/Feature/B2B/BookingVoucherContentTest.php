<?php

declare(strict_types=1);

namespace Tests\Feature\B2B;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

/**
 * Voucher content: one cancellation line shared by the confirmation email and the voucher PDF,
 * plus room type and board captured at draft time. RateHawk is mocked and mail is captured.
 */
final class BookingVoucherContentTest extends TestCase
{
    use DatabaseTransactions;
    use B2BBookingApiFixtures;

    private const NOW = '2026-12-09T12:00:00Z';
    private const CHARGES = 'Cancellation charges apply. Contact Royal Vacation for details.';
    private const NON_REFUNDABLE = 'This booking is non-refundable.';
    private const VERIFY = 'Contact Royal Vacation to verify cancellation terms.';

    /** Data the voucher PDF was rendered from in this request (captured from the real render). */
    private array $rendered = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        Carbon::setTestNow(Carbon::parse(self::NOW));
        CarbonImmutable::setTestNow(CarbonImmutable::parse(self::NOW));
        View::composer('invoices.voucher', function ($view): void {
            $this->rendered[] = $view->getData()['invoice'];
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public static function cancellationCases(): array
    {
        $tiers = fn (?string $free, string $after) => $free === null
            ? [['start_at' => null, 'end_at' => null, 'amount_charge' => $after, 'amount_show' => $after]]
            : [['start_at' => null, 'end_at' => $free, 'amount_charge' => '0.00', 'amount_show' => '0.00'],
               ['start_at' => $free, 'end_at' => null, 'amount_charge' => $after, 'amount_show' => $after]];

        return [
            // Supplier deadline 20 Dec 10:00 UTC -> Royal deadline 18 Dec 10:00 UTC.
            'free cancellation, Royal deadline ahead' => [
                ['free_cancellation_before' => '2026-12-20T10:00:00', 'policies' => $tiers('2026-12-20T10:00:00', '42.00')],
                'Free cancellation until 18 Dec 2026', 'free_cancellation', '2026-12-18'],
            'non-refundable' => [
                ['free_cancellation_before' => null, 'policies' => $tiers(null, '42.00')],
                self::NON_REFUNDABLE, 'non_refundable', null],
            'partial charge' => [
                ['free_cancellation_before' => null, 'policies' => $tiers(null, '21.00')],
                self::CHARGES, 'partial_refund', null],
            'Royal deadline passed, supplier deadline ahead' => [
                ['free_cancellation_before' => '2026-12-10T10:00:00', 'policies' => $tiers('2026-12-10T10:00:00', '42.00')],
                self::CHARGES, 'conditional', null],
            'both deadlines passed' => [
                ['free_cancellation_before' => '2026-12-05T10:00:00', 'policies' => $tiers('2026-12-05T10:00:00', '42.00')],
                self::NON_REFUNDABLE, 'non_refundable', null],
            'unverified policy' => [['policies' => []], self::VERIFY, 'unavailable', null],
            'missing policy row' => [null, self::VERIFY, 'unavailable', null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cancellationCases')]
    public function test_email_and_voucher_share_one_customer_safe_cancellation_line(?array $penalties, string $line, string $type, ?string $until): void
    {
        [$booking, $token] = $this->confirmedBooking($penalties, missingPolicy: $penalties === null);

        $email = $this->emailBody();
        $this->assertCount(1, $this->rendered, 'The emailed voucher PDF is rendered exactly once.');
        $pdfData = $this->rendered[0];
        $this->assertStringContainsString('Cancellation: ' . e($line), $email);
        $this->assertSame($line, $pdfData['cancellation']['message']);
        $this->assertSame(
            ['type' => $type, 'is_refundable' => match ($type) { 'free_cancellation', 'partial_refund' => true, 'non_refundable' => false, default => null },
             'free_cancellation_until' => $until, 'message' => $line],
            $pdfData['cancellation'],
            'Only the allowlisted cancellation fields are exposed.'
        );

        $html = view('invoices.voucher', ['invoice' => $pdfData, 'branding' => ['company_name' => 'Agency']])->render();
        $this->assertStringContainsString('<p>' . e($line) . '</p>', $html);

        $json = $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/voucher")->assertOk()->json('data.cancellation');
        $this->assertSame($pdfData['cancellation'], $json, 'Voucher JSON matches the emailed PDF.');

        foreach (['email' => $email, 'pdf' => $html, 'json' => json_encode($json)] as $where => $text) {
            $this->assertDoesNotMatchRegularExpression('/\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $text, "$where has no raw ISO timestamp");
            $this->assertDoesNotMatchRegularExpression('/\b(20|10|5|05) Dec 2026\b/', $text, "$where shows no supplier or past date");
            $this->assertStringNotContainsString('supplier_deadline', $text);
            $this->assertStringNotContainsString('penalty', $text);
        }
    }

    public function test_room_type_and_board_are_stored_at_draft_time_and_shown_without_internal_pricing(): void
    {
        [$booking, $token] = $this->confirmedBooking(null, rate: [
            'room_name' => '  Deluxe   King Room ',
            'meal' => 'half-board',
            'meal_data' => ['value' => 'half-board', 'has_breakfast' => true, 'no_child_meal' => false],
        ]);

        $details = DB::table('rt_hotel_booking_details')->where('booking_id', $booking)->first();
        $this->assertSame(['Deluxe King Room', 'half-board', 'half-board', true],
            [$details->room_name, $details->meal_code, $details->meal_name, (bool) $details->has_breakfast]);

        $voucher = $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/voucher")->assertOk()
            ->assertJsonPath('data.room_name', 'Deluxe King Room')
            ->assertJsonPath('data.board', 'Half board')
            ->assertJsonPath('data.hotel_confirmation_reference', null)
            ->json('data');
        $this->assertSame('Deluxe King Room', $this->rendered[0]['room_name']);
        $html = view('invoices.voucher', ['invoice' => $this->rendered[0], 'branding' => ['company_name' => 'Agency']])->render();
        $this->assertStringContainsString('<th>Room type</th><td>Deluxe King Room</td>', $html);
        $this->assertStringContainsString('<th>Board</th><td>Half board</td>', $html);
        $this->assertStringContainsString('<th>Hotel confirmation</th><td>Pending hotel confirmation</td>', $html);
        $this->assertStringContainsString('<th>Reservation reference</th><td>', $html);
        $this->assertStringNotContainsString('<th>Reservation reference</th><td>Not available</td>', $html);

        foreach (['email' => $this->emailBody(), 'pdf' => $html, 'json' => json_encode($voucher)] as $where => $text) {
            foreach ([self::SUPPLIER_COST, self::PURCHASE, 'markup', 'commission', 'supplier_cost', 'agency_purchase_price', 'book_hash', 'p-fixture'] as $secret) {
                $this->assertStringNotContainsStringIgnoringCase($secret, $text, "$where leaks $secret");
            }
        }
    }

    public function test_unknown_meal_code_falls_back_to_supplier_name_then_code(): void
    {
        [$booking, $token] = $this->confirmedBooking(null, rate: ['meal' => 'some-new-plan', 'meal_data' => ['value' => 'Chef special plan']]);
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/voucher")->assertOk()
            ->assertJsonPath('data.board', 'Chef special plan');

        DB::table('rt_hotel_booking_details')->where('booking_id', $booking)->update(['meal_name' => null]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/voucher")->assertOk()
            ->assertJsonPath('data.board', 'some-new-plan');
    }

    public function test_bookings_without_stored_room_or_board_show_fallback_text(): void
    {
        [$booking, $token] = $this->confirmedBooking(null, beforeConfirm: function (string $booking): void {
            // Bookings drafted before the migration have NULL columns.
            DB::table('rt_hotel_booking_details')->where('booking_id', $booking)
                ->update(['room_name' => null, 'meal_code' => null, 'meal_name' => null, 'has_breakfast' => null]);
        });

        $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/voucher")->assertOk()
            ->assertJsonPath('data.room_name', null)->assertJsonPath('data.board', null);
        $html = view('invoices.voucher', ['invoice' => $this->rendered[0], 'branding' => ['company_name' => 'Agency']])->render();
        $this->assertStringContainsString('<th>Room type</th><td>Not specified</td>', $html);
        $this->assertStringContainsString('<th>Board</th><td>Not specified</td>', $html);
        $this->assertStringNotContainsString('Not recorded</td></tr>' . "\n" . '</table>', $html);
    }

    public function test_draft_and_pending_bookings_still_have_no_voucher(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $booking = $this->draftWith($user, $token, $company, []);
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/voucher")->assertNotFound();
        DB::table('rt_bookings')->where('id', $booking)->update(['status' => 'pending_supplier']);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/voucher")->assertNotFound();
        $this->assertSame([], $this->rendered);
    }

    // ---------------------------------------------------------------- helpers

    private function confirmedBooking(?array $penalties, array $rate = [], bool $missingPolicy = false, ?\Closure $beforeConfirm = null): array
    {
        $company = $this->company();
        [$user, $token] = $this->member($company);
        if ($penalties !== null) {
            $rate['payment_options']['payment_types'][0] = $this->prebookRate()['payment_options']['payment_types'][0]
                + ['cancellation_penalties' => $penalties];
        }
        $booking = $this->draftWith($user, $token, $company, $rate);
        if ($missingPolicy) {
            DB::table('rt_booking_cancellation_policies')->where('booking_id', $booking)->delete();
        }
        if ($beforeConfirm) {
            $beforeConfirm($booking);
        }
        Cache::put('ratehawk:hotel-content:sandbox:en:123456', ['name' => 'Voucher Hotel', 'address' => 'Dubai'], 60);
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [['status' => 'ok', 'error' => null, 'data' => null]],
            'status' => [['status' => 'ok', 'error' => null, 'data' => null]]]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/{$booking}/confirm", ['accept_price' => true])->assertOk();
        $this->assertSame('confirmed', DB::table('rt_bookings')->where('id', $booking)->value('status'));
        $this->app['auth']->forgetGuards();

        return [$booking, $token];
    }

    private function draftWith($user, string $token, string $company, array $rate): string
    {
        $this->supplierId();
        $review = $this->review($user, $company, ['rate' => array_replace_recursive($this->prebookRate(), $rate)]);
        $response = $this->withToken($token)->withHeader('Idempotency-Key', 'draft-' . Str::random(20))
            ->postJson('/api/v1/b2b/bookings/draft', $this->draftBody($review))->assertCreated();
        $this->app['auth']->forgetGuards();

        return (string) $response->json('booking_id');
    }

    private function emailBody(): string
    {
        $messages = Mail::mailer()->getSymfonyTransport()->messages()
            ->filter(fn ($sent) => str_starts_with($sent->getOriginalMessage()->getSubject(), 'Royal Travel booking confirmed'))
            ->values();
        $this->assertCount(1, $messages);
        $this->assertCount(2, $messages[0]->getOriginalMessage()->getAttachments(), 'Invoice and voucher PDFs stay attached.');

        return $messages[0]->getOriginalMessage()->getHtmlBody();
    }
}
