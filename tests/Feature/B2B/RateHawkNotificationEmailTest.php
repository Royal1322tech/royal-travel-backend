<?php

namespace Tests\Feature\B2B;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

/**
 * RateHawk's own booking/cancellation emails contain the supplier net price, so the only address
 * sent to RateHawk as user.email is the Royal-owned RATEHAWK_NOTIFICATION_EMAIL. The agency's
 * contact email stays with the booking and still receives Royal's own emails. RateHawk is mocked;
 * mail is captured by the array transport.
 */
final class RateHawkNotificationEmailTest extends TestCase
{
    use DatabaseTransactions, B2BBookingApiFixtures;

    private const NOTIFY = 'ratehawk-mailbox@royal.test';
    private const CONTACT = 'agent@example.com'; // contact_email typed in the draft (fixture)
    private const OK = ['status' => 'ok', 'error' => null, 'data' => null];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        config(['services.ratehawk.notification_email' => self::NOTIFY, 'mail.default' => 'array',
            'mail.from.address' => 'sender@royal.test', 'booking_mail.royal_inbox' => 'royal-inbox@royal.test']);
    }

    public function test_b2b_finish_sends_only_the_configured_mailbox_and_royal_emails_still_reach_the_contact(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $booking = $this->createDraft($user, $token, $company);
        $supplier = $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::OK], 'status' => [self::OK]]);

        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])
            ->assertOk()->assertJsonPath('status', 'confirmed');

        $finish = collect($supplier->calls)->firstWhere(0, 'finish')[1];
        $this->assertSame(['email' => self::NOTIFY, 'phone' => '+201000000001'], $finish['user'], 'user.email is the Royal mailbox; phone unchanged');
        $this->assertArrayHasKey('amount_sell_b2b2c', $finish['partner'], 'resale price still sent in the B2B flow');
        $payload = json_encode($supplier->calls, JSON_THROW_ON_ERROR);
        foreach ([self::CONTACT, 'mona@example.com', $user->email, 'royal-inbox@royal.test', 'sender@royal.test'] as $never) {
            $this->assertStringNotContainsString($never, $payload, "$never must never be sent to RateHawk");
        }

        // The typed contact email is still stored and still receives Royal's own confirmation email.
        $this->assertSame(self::CONTACT, \Illuminate\Support\Facades\Crypt::decryptString(
            DB::table('rt_booking_supplier_contacts')->where('booking_id', $booking)->value('email_encrypted')));
        $messages = Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage());
        $confirmation = $messages->filter(fn ($m) => str_starts_with($m->getSubject(), 'Royal Travel booking confirmed'));
        $this->assertCount(1, $confirmation);
        $this->assertSame(self::CONTACT, $confirmation->first()->getTo()[0]->getAddress());
        $this->assertCount(3, $confirmation->first()->getAttachments(), 'invoice and voucher still attached');
        foreach ($messages as $message) {
            $this->assertNotSame(self::NOTIFY, $message->getTo()[0]->getAddress(), 'Royal never emails the RateHawk mailbox');
        }
    }

    /** @return array<string, array{0: ?string}> */
    public static function missingSettings(): array
    {
        return ['unset' => [null], 'empty' => [''], 'blank' => ['   '], 'not an email' => ['royal-mailbox']];
    }

    /** @dataProvider missingSettings */
    public function test_b2b_confirm_stops_with_503_before_any_supplier_or_wallet_work_when_not_configured(?string $value): void
    {
        config(['services.ratehawk.notification_email' => $value]);
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $booking = $this->createDraft($user, $token, $company);
        $supplier = $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::OK], 'status' => [self::OK]]);

        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])
            ->assertStatus(503)->assertJsonPath('message', 'Booking contact configuration unavailable.')
            ->assertJsonPath('code', 'BOOKING_CONTACT_CONFIGURATION_UNAVAILABLE');

        $this->assertSame([], $supplier->calls, 'no RateHawk call');
        $this->assertSame('draft', DB::table('rt_bookings')->where('id', $booking)->value('status'));
        $this->assertSame(0, DB::table('rt_supplier_booking_attempts')->where('booking_id', $booking)->count());
        $this->assertSame(0, DB::table('rt_financial_reservations')->where('booking_id', $booking)->count());
        $this->assertSame(0, (int) $this->wallet($company)->wallet_reserved_cents);
        $this->assertSame(50000, (int) $this->wallet($company)->wallet_cents);
        $this->assertSame(0, DB::table('rt_b2b_finance_entries')->where('company_id', $company)->count());
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());
    }
}
