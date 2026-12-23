<?php

declare(strict_types=1);

namespace Tests\Feature\B2B;

use App\Services\Suppliers\RateHawk\RateHawkClient;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

/**
 * B2B booking draft, confirmation, status and employee booking lists over HTTP.
 * Supplier HTTP is always mocked: these tests prove local state handling only,
 * not a real RateHawk booking.
 */
final class B2BBookingConfirmationApiTest extends TestCase
{
    use DatabaseTransactions;
    use B2BBookingApiFixtures;

    private const OK_STATUS = ['status' => 'ok', 'error' => null, 'data' => null];
    private const PROCESSING = ['status' => 'processing', 'error' => null, 'data' => null];
    private const FINISH_OK = ['status' => 'ok', 'error' => null, 'data' => null];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
    }

    private function confirm(string $token, string $bookingId, array $body = ['accept_price' => true])
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson("/api/v1/b2b/bookings/{$bookingId}/confirm", $body);
    }

    // --------------------------------------------------------------- draft

    public function test_draft_persists_verified_context_and_passes_deferred_price_constraint(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $this->supplierId();

        $response = $this->withToken($token)->withHeader('Idempotency-Key', 'draft-key-0000000001')
            ->postJson('/api/v1/b2b/bookings/draft', $this->draftBody($this->review($user, $companyId)))
            ->assertCreated()
            ->assertJson([
                'status' => 'draft', 'currency' => 'USD', 'customer_total' => self::SELLING,
                'agency_purchase_price' => self::PURCHASE, 'next_step' => 'confirm',
                'payment_collected' => false, 'supplier_booking_created' => false,
            ]);
        // Before the fix the deferred rt_booking_price_consistency trigger rejected every draft at COMMIT.
        $this->assertDeferredConstraintsHold();

        $bookingId = $response->json('booking_id');
        $booking = DB::table('rt_bookings')->where('id', $bookingId)->first();
        // The wallet is charged the final customer selling price (2026-12-07 business rule).
        $this->assertSame(0, bccomp((string) $booking->approved_total, self::SELLING, 6));
        $this->assertSame($this->supplierId(), (string) $booking->supplier_id);

        $snapshots = DB::table('rt_booking_price_snapshots')->where('booking_id', $bookingId)->orderBy('version')->get();
        $this->assertCount(2, $snapshots);
        $this->assertSame(0, bccomp((string) $snapshots[0]->customer_total, self::SELLING, 6));
        $this->assertSame(0, bccomp((string) $snapshots[0]->company_markup, bcsub(self::SELLING, self::PURCHASE, 2), 6));
        $this->assertNotNull($snapshots[0]->approved_at);
        $this->assertSame(0, bccomp((string) $snapshots[1]->customer_total, self::SELLING, 6));
        foreach ($snapshots as $snapshot) {
            $this->assertSame(0, bccomp((string) $snapshot->supplier_cost, self::SUPPLIER_COST, 6));
            $this->assertSame(0, bccomp(bcadd((string) $snapshot->supplier_cost, (string) $snapshot->admin_markup, 6), self::PURCHASE, 6));
        }

        $contact = DB::table('rt_booking_supplier_contacts')->where('booking_id', $bookingId)->first();
        $this->assertSame('agent@example.com', Crypt::decryptString($contact->email_encrypted));
        $this->assertStringNotContainsString('agent@example.com', $contact->email_encrypted);
        $this->assertSame('p-fixture-prebook-hash', DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $bookingId)->value('prebook_hash'));
        $this->assertSame(7, (int) DB::table('rt_booking_guests')->where('booking_id', $bookingId)->where('guest_type', 'child')->value('age'));

        // Read API still shows the agency selling price, never cost or markups.
        $this->app['auth']->forgetGuards();
        $read = $this->withToken($token)->getJson("/api/v1/b2b/bookings/{$bookingId}")->assertOk();
        $this->assertSame(self::SELLING, $read->json('data.customer_total'));
        $this->assertNoInternalData($read->getContent());
        $this->assertNoInternalData($response->getContent());
    }

    public function test_draft_replay_returns_same_booking(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $this->supplierId();
        $body = $this->draftBody($this->review($user, $companyId));
        $first = $this->withToken($token)->withHeader('Idempotency-Key', 'replay-key-000000001')->postJson('/api/v1/b2b/bookings/draft', $body)->assertCreated();
        $second = $this->withToken($token)->withHeader('Idempotency-Key', 'replay-key-000000001')->postJson('/api/v1/b2b/bookings/draft', $body)->assertCreated();
        $this->assertSame($first->json('booking_id'), $second->json('booking_id'));
        $this->assertSame(1, DB::table('rt_bookings')->where('company_id', $companyId)->count());
    }

    public function test_draft_requires_supplier_contact_and_room_assignment(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $review = $this->review($user, $companyId);
        $body = $this->draftBody($review);
        unset($body['contact_email'], $body['contact_phone'], $body['guests'][0]['room_index']);
        $this->withToken($token)->withHeader('Idempotency-Key', 'contact-key-00000001')->postJson('/api/v1/b2b/bookings/draft', $body)
            ->assertUnprocessable()->assertJsonValidationErrors(['contact_email', 'contact_phone', 'guests.0.room_index']);
    }

    public function test_draft_rejects_room_child_age_and_name_mismatches(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $this->supplierId();
        $cases = [
            'unknown room' => fn (array $b) => array_replace_recursive($b, ['guests' => [1 => ['room_index' => 3]]]),
            'wrong child age' => fn (array $b) => array_replace_recursive($b, ['guests' => [2 => ['age' => 9]]]),
            'supplier-invalid name' => fn (array $b) => array_replace_recursive($b, ['guests' => [1 => ['first_name' => 'J0hn']]]),
        ];
        foreach ($cases as $label => $mutate) {
            $this->withToken($token)->withHeader('Idempotency-Key', 'mismatch-' . Str::random(16))
                ->postJson('/api/v1/b2b/bookings/draft', $mutate($this->draftBody($this->review($user, $companyId))))
                ->assertStatus(422);
        }
        $this->withToken($token)->withHeader('Idempotency-Key', 'mismatch-' . Str::random(16))
            ->postJson('/api/v1/b2b/bookings/draft', array_replace_recursive($this->draftBody($this->review($user, $companyId)), ['guests' => [2 => ['age' => null]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('guests.2.age');
        $this->assertSame(0, DB::table('rt_bookings')->where('company_id', $companyId)->count());
    }

    public function test_draft_rejects_expired_prebook_non_usd_and_inconsistent_prices(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $this->supplierId();
        $post = fn (array $overrides) => $this->withToken($token)->withHeader('Idempotency-Key', 'price-' . Str::random(16))
            ->postJson('/api/v1/b2b/bookings/draft', $this->draftBody($this->review($user, $companyId, $overrides)));

        $post(['prebook_verified_at' => now()->subMinutes(11)->toIso8601String()])->assertStatus(410);
        $post(['price' => ['verified' => true, 'selling_price' => '2000.00', 'agency_purchase_price' => '1800.00', 'currency' => 'EGP']])->assertStatus(409);
        $post(['price' => ['verified' => true, 'selling_price' => '55.00', 'agency_purchase_price' => '40.00', 'currency' => 'USD']])->assertStatus(409);
        $post(['price' => ['verified' => true, 'selling_price' => '44.00', 'agency_purchase_price' => '46.20', 'currency' => 'USD']])->assertStatus(409);
        $post(['rate' => array_replace($this->prebookRate(), ['daily_prices' => ['1.00']])])->assertStatus(409);
        $post(['hotelpage_book_hash' => null])->assertStatus(409);
        $this->assertSame(0, DB::table('rt_bookings')->where('company_id', $companyId)->count());
    }

    public static function checkoutCurrencies(): array
    {
        return [['USD', '1'], ['EGP', '50.123456789012'], ['SAR', '3.75']];
    }

    #[DataProvider('checkoutCurrencies')]
    public function test_checkout_quote_preserves_display_currency_and_usd_settlement(string $currency, string $rate): void
    {
        $companyId = $this->company(50000);
        [$user, $token] = $this->member($companyId);
        $this->supplierId();
        $this->forbidSupplier();
        $display = \App\Services\Pricing\HotelCurrencyQuoteService::convertAtRate(self::SELLING, $rate);
        $purchase = \App\Services\Pricing\HotelCurrencyQuoteService::convertAtRate(self::PURCHASE, $rate);
        $review = $this->review($user, $companyId, [
            'price' => ['verified' => true, 'currency' => $currency, 'selling_price' => $display, 'agency_purchase_price' => $purchase],
            'settlement' => ['currency' => 'USD', 'selling_price' => self::SELLING, 'agency_purchase_price' => self::PURCHASE, 'exchange_rate' => $rate],
        ]);
        $checkout = ['currency' => $currency, 'amount' => $display, 'amount_minor' => (int) bcmul($display, '100', 0), 'wallet_currency' => 'USD', 'wallet_amount_minor' => 5500];
        $draft = $this->withToken($token)->withHeader('Idempotency-Key', 'checkout-'.Str::random(20))
            ->postJson('/api/v1/b2b/bookings/draft', $this->draftBody($review))->assertCreated()
            ->assertJson(['checkout' => $checkout, 'currency' => 'USD', 'customer_total' => self::SELLING]);
        $booking = $draft->json('booking_id');
        $this->assertDeferredConstraintsHold();
        $this->assertDatabaseHas('rt_booking_checkout_quotes', ['booking_id' => $booking, 'currency' => $currency, 'wallet_amount_minor' => 5500]);
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking")->assertOk()->assertJsonPath('data.checkout', $checkout);
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/status")->assertOk()->assertJsonPath('checkout', $checkout);

        config(['bank_topup.enabled' => true]);
        $bank = DB::table('rt_bank_accounts')->insertGetId(['bank_name' => 'Synthetic', 'account_name' => 'Synthetic', 'account_number' => 'TEST', 'iban' => 'TEST', 'currency' => $currency, 'is_active' => true]);
        $transfer = app(\App\Services\Finance\BankTopupService::class)->instructions($companyId, $user->id, [
            'bank_account_id' => $bank, 'booking_id' => $booking, 'currency' => $currency,
            'amount_cents' => $checkout['amount_minor'], 'request_key' => 'checkout-transfer',
        ]);
        $this->assertSame(5500, (int) $transfer->wallet_credit_cents);
        $this->assertSame(0, bccomp($rate, $transfer->exchange_rate, 12));

        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::FINISH_OK], 'status' => [self::OK_STATUS]]);
        $this->confirm($token, $booking)->assertOk()->assertJsonPath('checkout', $checkout)->assertJsonPath('payment.currency', 'USD');
        $this->assertSame(44500, (int) $this->wallet($companyId)->wallet_cents);
    }

    // ------------------------------------------------------- confirmation

    public function test_confirm_full_success_reserves_and_captures_the_selling_price_once(): void
    {
        $companyId = $this->company(50000);
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $supplier = $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::FINISH_OK], 'status' => [self::OK_STATUS]]);

        $response = $this->confirm($token, $bookingId)->assertOk()
            ->assertJson(['booking_id' => $bookingId, 'status' => 'confirmed', 'confirmation_state' => 'confirmed']);
        $this->assertNotNull($response->json('confirmed_at'));
        $this->assertNoInternalData($response->getContent());

        $finish = collect($supplier->calls)->firstWhere(0, 'finish')[1];
        $this->assertSame(['type' => 'deposit', 'amount' => self::SUPPLIER_COST, 'currency_code' => 'USD'], $finish['payment_type']);
        $this->assertSame([
            'email' => config('services.ratehawk.notification_email'), // Royal-owned RateHawk mailbox only
            'phone' => '+201000000001',
        ], $finish['user']);
        $this->assertCount(3, $finish['rooms'][0]['guests']);
        $this->assertSame(['form', 'finish', 'status'], array_column($supplier->calls, 0));

        $wallet = $this->wallet($companyId);
        $this->assertSame(50000 - 5500, (int) $wallet->wallet_cents);
        $this->assertSame(0, (int) $wallet->wallet_reserved_cents);
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:{$bookingId}:wallet:capture")->count());

        // Repeat: no supplier call, no second capture.
        $this->forbidSupplier();
        $this->confirm($token, $bookingId)->assertOk()->assertJsonPath('status', 'confirmed');
        $this->assertSame(50000 - 5500, (int) $this->wallet($companyId)->wallet_cents);
        $this->assertSame(1, DB::table('rt_financial_reservations')->where('booking_id', $bookingId)->count());
        $this->assertDeferredConstraintsHold();
    }

    public static function logoFormats(): array
    {
        return [['jpg', 'image/jpeg'], ['png', 'image/png'], ['webp', 'image/webp']];
    }

    #[DataProvider('logoFormats')]
    public function test_voucher_uses_royal_branding_with_or_without_a_valid_company_logo(string $extension, string $mime): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $booking = $this->createDraft($user, $token, $company);
        $png = file_get_contents(base_path('tests/Fixtures/company-logo.' . $extension));
        $paths = [];
        app(\App\Modules\Identity\Services\RegistrationDocuments::class)->store($company, $user->id, [
            'company_logo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('logo.' . $extension, $png),
        ], $paths);
        $brand = app(\App\Services\Bookings\BookingDocumentBranding::class);
        $logo = file_get_contents(resource_path('images/branding/royal-vacation-logo.jpeg'));
        $royalUri = 'data:image/jpeg;base64,' . base64_encode($logo);
        $this->assertSame($royalUri, $brand->resolve($booking)['logo_data_uri']);
        $this->assertSame($png, \Illuminate\Support\Facades\Storage::disk('local')->get($paths[0]));
        $foreign = $this->company();
        [$other, $otherToken] = $this->member($foreign);
        $otherBooking = $this->createDraft($other, $otherToken, $foreign);
        $this->assertSame($royalUri, $brand->resolve($otherBooking)['logo_data_uri']);
        Cache::put('ratehawk:hotel-content:sandbox:en:123456', ['name' => 'Verified Hotel', 'address' => 'Dubai, UAE'], 60);
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::FINISH_OK], 'status' => [self::OK_STATUS]]);
        $this->confirm($token, $booking)->assertOk();
        $message = $this->customerMessages()->first()->getOriginalMessage();
        $attachments = $message->getAttachments();
        $this->assertCount(3, $attachments);
        foreach (array_slice($attachments, 0, 2) as $attachment) {
            $this->assertStringContainsString($logo, $attachment->getBody());
        }
        $this->assertSame('inline', $attachments[2]->getDisposition());
        $this->assertSame($logo, $attachments[2]->getBody());
        $this->assertStringContainsString('cid:' . $attachments[2]->getContentId(), $message->getHtmlBody());
        $voucher = $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/voucher")->assertOk()
            ->assertJsonPath('data.hotel_name', 'Verified Hotel')->assertJsonPath('data.hotel_address', 'Dubai, UAE')
            ->assertJsonMissingPath('data.total')->assertJsonMissingPath('data.cancellation.supplier_deadline')->json('data');
        $this->assertSame(['company_name', 'logo_available'], array_keys($voucher['branding']));
        $this->assertTrue($voucher['branding']['logo_available']);
        $html = view('invoices.voucher', ['invoice' => $voucher, 'branding' => $brand->resolve($booking)])->render();
        $this->assertStringContainsString($royalUri, $html);
        $this->assertStringContainsString('width="132" height="88"', $html);
        $this->assertStringNotContainsString(base64_encode($png), $html);
        $this->assertStringContainsString(e($voucher['company_name']), $html);
        $this->assertSame('Voucher-' . $voucher['booking_no'] . '.pdf', $attachments[1]->getFilename());
        $download = $this->get("/api/v1/b2b/bookings/$booking/voucher/download")->assertOk();
        $this->assertStringStartsWith('%PDF-', $download->getContent());
        $this->assertStringContainsString($logo, $download->getContent());
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->get("/api/v1/b2b/bookings/$booking/voucher/download")->assertNotFound();
        \Illuminate\Support\Facades\Storage::disk('local')->put($paths[0], '<svg onload="bad()"></svg>');
        $this->assertSame($royalUri, $brand->resolve($booking)['logo_data_uri']);
        $this->assertNotNull($brand->resolve($booking)['company_name']);
        $pdf = app(\App\Services\Bookings\BookingInvoicePdfService::class)->renderDocument('invoices.voucher', $voucher);
        $this->assertStringStartsWith('%PDF-', $pdf);
    }

    public function test_voucher_render_failure_sends_neither_attachment_and_retries_once(): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $booking = $this->createDraft($user, $token, $company);
        $fail = true;
        View::composer('invoices.voucher', function () use (&$fail) {
            if ($fail) throw new RuntimeException('Synthetic voucher renderer failure');
        });
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::FINISH_OK], 'status' => [self::OK_STATUS]]);
        $this->confirm($token, $booking)->assertOk()->assertJsonPath('status', 'confirmed');
        $this->assertCount(0, $this->customerMessages());
        $this->assertDatabaseHas('rt_b2b_invoice_mail_deliveries', ['booking_id' => $booking, 'state' => 'pending']);
        $fail = false;
        app(\App\Services\Bookings\B2BConfirmationInvoice::class)->deliver($booking);
        app(\App\Services\Bookings\B2BConfirmationInvoice::class)->deliver($booking);
        $this->assertCount(1, $this->customerMessages());
        $this->assertCount(3, $this->customerMessages()->first()->getOriginalMessage()->getAttachments());
    }

    public function test_customer_mail_attaches_the_existing_invoice_and_does_not_send_twice(): void
    {
        $companyId = $this->company(50000);
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        Cache::put('ratehawk:hotel-content:sandbox:en:123456', ['name' => 'Invoice Test Hotel'], 60);
        $rendered = [];
        View::composer('invoices.booking', function ($view) use (&$rendered): void {
            $rendered[] = $view->getData()['invoice'];
        });
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::FINISH_OK], 'status' => [self::OK_STATUS]]);

        $this->assertCount(0, $this->customerMessages());
        $this->confirm($token, $bookingId)->assertOk()->assertJsonPath('status', 'confirmed');
        $api = $this->withToken($token)->getJson("/api/v1/b2b/bookings/{$bookingId}/invoice")->assertOk();
        $data = $api->json('data');
        $this->assertSame(self::SELLING, $data['total']);
        $this->assertNull($data['cancellation']);
        $this->assertSame('USD', $data['currency']);
        $this->assertSame('Invoice Test Hotel', $data['hotel_name']);
        $this->assertSame('Mona Hassan', $data['customer_name']);
        $this->assertSame('Jane Doe', $data['guests'][0]['name']);
        $this->assertSame(1, $data['guests'][0]['room']);
        $this->assertSame([$data], $rendered);
        $this->assertNoInternalData($api->getContent());

        $messages = $this->customerMessages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame('agent@example.com', $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('USD 55.00', $message->getHtmlBody());
        $this->assertStringNotContainsString('46.20', $message->getHtmlBody());
        $this->assertCount(3, $message->getAttachments());
        $attachment = $message->getAttachments()[0];
        $this->assertSame('Invoice-' . $data['invoice_no'] . '.pdf', $attachment->getFilename());
        $this->assertSame('application/pdf', $attachment->getMediaType() . '/' . $attachment->getMediaSubtype());
        $this->assertStringStartsWith('%PDF-', $attachment->getBody());
        $this->assertStringContainsString('%%EOF', $attachment->getBody());
        $this->assertMatchesRegularExpression('~/MediaBox\s*\[0(?:\.\d+)? 0(?:\.\d+)? 595\.\d+ 841\.\d+\]~', $attachment->getBody());
        $download = $this->withToken($token)->get("/api/v1/b2b/bookings/{$bookingId}/invoice/download")
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $download->getContent());
        $this->assertSame([$data, $data], $rendered);

        $this->forbidSupplier();
        $this->confirm($token, $bookingId)->assertOk();
        app(\App\Services\Bookings\B2BConfirmationInvoice::class)->deliver($bookingId);
        $this->assertCount(1, $this->customerMessages());
        $this->assertSame(1, DB::table('rt_invoices')->where('invoice_no', $data['invoice_no'])->count());
    }

    public function test_invoice_retry_never_replays_booking_or_an_ambiguous_email(): void
    {
        $companyId = $this->company(50000);
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $failPdf = true;
        View::composer('invoices.booking', function () use (&$failPdf): void {
            if ($failPdf) {
                throw new RuntimeException('Simulated renderer failure before sending.');
            }
        });
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::FINISH_OK], 'status' => [self::OK_STATUS]]);
        $this->confirm($token, $bookingId)->assertOk()->assertJsonPath('status', 'confirmed');

        $delivery = DB::table('rt_b2b_invoice_mail_deliveries')->where('booking_id', $bookingId);
        $invoiceId = $delivery->value('invoice_id');
        $this->assertSame('pending', $delivery->value('state'));
        $this->assertCount(0, $this->customerMessages());

        $failPdf = false;
        Event::listen(MessageSent::class, function (MessageSent $event): void {
            if (str_starts_with($event->message->getSubject(), 'Royal Travel booking confirmed')) {
                throw new RuntimeException('Simulated failure after transport accepted message.');
            }
        });
        $this->forbidSupplier();
        $this->travel(6)->minutes();
        $this->artisan('bookings:deliver-pending-invoices')->assertSuccessful();
        $this->assertSame('review', $delivery->value('state'));
        $this->assertCount(1, $this->customerMessages());
        $this->artisan('bookings:deliver-pending-invoices')->assertSuccessful();
        $this->artisan('bookings:deliver-pending-invoices', ['--retry-reviewed' => $bookingId])->assertFailed();
        $this->assertCount(1, $this->customerMessages());
        $this->assertSame($invoiceId, $delivery->value('invoice_id'));
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:{$bookingId}:wallet:capture")->count());
        $this->assertSame('confirmed', DB::table('rt_bookings')->where('id', $bookingId)->value('status'));
    }

    public function test_unconfirmed_booking_states_cannot_issue_or_send_an_invoice(): void
    {
        $companyId = $this->company(50000);
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $booking = \App\Modules\Bookings\Models\Booking::findOrFail($bookingId);
        $invoices = app(\App\Services\Bookings\B2BConfirmationInvoice::class);
        foreach (['draft', 'pending_supplier', 'failed'] as $status) {
            $booking->status = $status;
            $booking->save();
            $invoices->record($booking);
            $invoices->deliver($bookingId);
        }
        $this->assertDatabaseMissing('rt_invoices', ['order_id' => $booking->order_id]);
        $this->assertDatabaseMissing('rt_b2b_invoice_mail_deliveries', ['booking_id' => $bookingId]);
        $this->assertCount(0, $this->customerMessages());
    }

    private function customerMessages()
    {
        return Mail::mailer()->getSymfonyTransport()->messages()
            ->filter(fn ($sent) => str_starts_with($sent->getOriginalMessage()->getSubject(), 'Royal Travel booking confirmed'))
            ->values();
    }

    public function test_processing_is_not_reported_confirmed_and_later_reconciles_once(): void
    {
        $companyId = $this->company(50000);
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::FINISH_OK], 'status' => [self::PROCESSING]]);

        $this->confirm($token, $bookingId)->assertOk()
            ->assertJson(['status' => 'draft', 'confirmation_state' => 'processing', 'confirmed_at' => null]);
        $this->assertSame(5500, (int) $this->wallet($companyId)->wallet_reserved_cents);
        $this->assertSame(50000, (int) $this->wallet($companyId)->wallet_cents);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/{$bookingId}/status")->assertOk()
            ->assertJsonPath('payment.mode', 'pay_now')->assertJsonPath('payment.status', 'held')->assertJsonPath('payment.can_pay', false)
            ->assertJson(['booking_id' => $bookingId, 'status' => 'draft', 'confirmation_state' => 'processing', 'confirmed_at' => null]);

        // Scheduled reconciliation checks status without replaying supplier finish.
        $this->assertCount(0, $this->customerMessages());
        $supplier = $this->fakeSupplier(['status' => [self::OK_STATUS]]);
        $account = DB::table('rt_b2b_finance_accounts')->where('company_id', $companyId);
        $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
        $this->confirm($token, $bookingId)->assertOk()->assertJsonPath('confirmation_state', 'processing');
        $this->assertSame([], $supplier->calls);
        $this->travel(5)->seconds();
        $account->update(['wallet_reserved_cents' => 0]);
        $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
        $this->withToken($token)->getJson("/api/v1/b2b/bookings/{$bookingId}/status")
            ->assertOk()->assertJsonPath('confirmation_state', 'processing')->assertJsonPath('payment.status', 'held');
        $this->assertSame('confirmation_received', $this->attemptState($bookingId));
        $this->assertSame(['status'], array_column($supplier->calls, 0));
        $account->update(['wallet_reserved_cents' => 5500]);
        $this->forbidSupplier();
        $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
        $this->assertSame('confirmed', DB::table('rt_bookings')->where('id', $bookingId)->value('status'));
        $this->assertSame(['status'], array_column($supplier->calls, 0));
        $this->assertCount(1, $this->customerMessages());
        $this->assertCount(3, $this->customerMessages()->first()->getOriginalMessage()->getAttachments());
        $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
        $this->assertCount(1, $this->customerMessages());
        $this->assertSame(50000 - 5500, (int) $this->wallet($companyId)->wallet_cents);
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:{$bookingId}:wallet:capture")->count());
    }

    public function test_insufficient_wallet_creates_no_attempt_and_calls_no_supplier(): void
    {
        $companyId = $this->company(5499);
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $this->forbidSupplier();
        $this->confirm($token, $bookingId)->assertUnprocessable()->assertJsonValidationErrors('wallet');
        $this->assertNull($this->attemptState($bookingId));
        $this->assertSame(0, (int) $this->wallet($companyId)->wallet_reserved_cents);
    }

    public function test_form_timeout_holds_funds_and_blocks_blind_retry(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $this->fakeSupplier(['form' => [new RuntimeException('cURL error 28: timeout')]]);

        $response = $this->confirm($token, $bookingId)->assertStatus(409)->assertJsonPath('confirmation_state', 'form_unknown');
        $this->assertStringNotContainsString('cURL', (string) $response->getContent());
        $this->assertSame(5500, (int) $this->wallet($companyId)->wallet_reserved_cents);

        $this->forbidSupplier();
        $this->confirm($token, $bookingId)->assertStatus(409);
        $this->assertSame('form_unknown', $this->attemptState($bookingId));
        $this->assertSame(5500, (int) $this->wallet($companyId)->wallet_reserved_cents);
    }

    public function test_unknown_finish_outcome_keeps_funds_held_then_reconciles_without_resending(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [new RuntimeException('HTTP 504')]]);

        $this->confirm($token, $bookingId)->assertStatus(409)->assertJsonPath('confirmation_state', 'finish_unknown');
        $this->assertSame('draft', DB::table('rt_bookings')->where('id', $bookingId)->value('status'));
        $this->assertSame(5500, (int) $this->wallet($companyId)->wallet_reserved_cents);

        $supplier = $this->fakeSupplier(['status' => [self::OK_STATUS]]);
        $this->confirm($token, $bookingId)->assertOk()->assertJsonPath('status', 'confirmed');
        $this->assertSame(['status'], array_column($supplier->calls, 0));
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['ok'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['soldout'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['book_limit'])]
    public function test_unknown_finish_and_status_are_polled_until_a_supplier_outcome(string $outcome): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $booking = $this->createDraft($user, $token, $company);
        $unknown = ['status' => 'error', 'error' => 'unknown'];
        $supplier = $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [$unknown],
            'status' => [$unknown, $outcome === 'ok' ? self::OK_STATUS : ['status' => 'error', 'error' => $outcome]]]);
        $this->freezeTime();
        $this->confirm($token, $booking)->assertStatus(409);
        $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
        $this->travel(4)->seconds();
        $this->confirm($token, $booking)->assertOk();
        $this->assertSame(['form', 'finish', 'status'], array_column($supplier->calls, 0));
        $this->assertDatabaseHas('rt_financial_reservations', ['booking_id' => $booking, 'state' => 'held']);
        $this->travel(1)->seconds();
        $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
        $this->travel(5)->seconds();
        $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
        $this->assertSame(['form', 'finish', 'status', 'status'], array_column($supplier->calls, 0));
        $this->assertDatabaseHas('rt_supplier_booking_attempts', ['booking_id' => $booking, 'status_poll_count' => 2,
            'state' => $outcome === 'ok' ? 'confirmed' : 'failed']);
        $this->assertDatabaseHas('rt_financial_reservations', ['booking_id' => $booking,
            'state' => $outcome === 'ok' ? 'captured' : 'released']);
    }

    public static function supplierOutcomes(): iterable
    {
        foreach (['booking_form_expired', 'rate_not_found', 'return_path_required'] as $code) {
            yield "finish $code" => ['finish', $code, 400, true];
        }
        foreach (['block', 'charge', 'soldout', 'provider', 'not_allowed', 'booking_finish_did_not_succeed', '3ds'] as $code) {
            yield "status $code" => ['status', $code, 200, true];
        }
        foreach (['finish', 'status'] as $endpoint) {
            foreach (['timeout', 'unknown', 'unrecognized'] as $code) {
                yield "$endpoint $code" => [$endpoint, $code, 200, false];
            }
        }
        yield 'request timeout overrides Finish body' => ['finish', 'rate_not_found', 408, false];
        yield 'rate limit overrides status body' => ['status', 'soldout', 429, false];
        yield '5xx finish overrides body' => ['finish', 'rate_not_found', 503, false];
        yield '5xx status overrides body' => ['status', 'soldout', 502, false];
        yield 'supplier cut-off reached' => ['status', 'book_limit', 200, true];
        yield 'status-only error at finish' => ['finish', 'charge', 200, false];
        yield 'finish-only error at status' => ['status', 'rate_not_found', 400, false];
    }

    #[DataProvider('supplierOutcomes')]
    public function test_endpoint_outcome_controls_settlement(string $endpoint, string $code, int $http, bool $terminal): void
    {
        $company = $this->company();
        [$user, $token] = $this->member($company);
        $id = $this->createDraft($user, $token, $company);
        $this->app->forgetInstance(RateHawkClient::class);
        $calls = [];
        Http::fake(function ($request) use (&$calls, $endpoint, $code, $http) {
            $kind = basename(rtrim($request->url(), '/'));
            $calls[] = $kind;
            if ($kind === 'form') {
                return Http::response(['status' => 'ok', 'data' => [
                    'partner_order_id' => $request['partner_order_id'], 'order_id' => 41345,
                    'payment_types' => [['type' => 'deposit', 'amount' => self::SUPPLIER_COST, 'currency_code' => 'USD']],
                ]]);
            }
            return $kind === $endpoint
                ? Http::response(['status' => 'error', 'error' => $code], $http)
                : Http::response(self::OK_STATUS);
        });
        $response = $this->confirm($token, $id);
        $expectedCalls = $endpoint === 'finish' ? ['form', 'finish'] : ['form', 'finish', 'status'];
        $this->assertSame($expectedCalls, $calls);
        $this->assertDatabaseHas('rt_supplier_booking_attempts', ['booking_id' => $id,
            'last_error_code' => ($http >= 500 || in_array($http, [408, 429], true)) ? 'http_'.$http : $code]);
        if ($terminal) {
            $response->assertOk()->assertJson(['status' => 'failed', 'confirmation_state' => 'failed']);
            $this->confirm($token, $id)->assertOk()->assertJsonPath('status', 'failed');
            $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
            $this->assertSame($expectedCalls, $calls);
            $this->assertDatabaseHas('rt_financial_reservations', ['booking_id' => $id, 'state' => 'released']);
            $this->assertSame(0, (int) $this->wallet($company)->wallet_reserved_cents);
        } else {
            $response->assertStatus($endpoint === 'finish' ? 409 : 200);
            $this->assertDatabaseHas('rt_financial_reservations', ['booking_id' => $id, 'state' => 'held']);
            $this->assertSame(5500, (int) $this->wallet($company)->wallet_reserved_cents);
            $confirmation = Cache::lock('b2b-confirm:'.$id, 300);
            $this->assertTrue($confirmation->get());
            $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
            $this->assertSame($expectedCalls, $calls);
            $confirmation->release();
            $this->travel(5)->seconds();
            $this->artisan('bookings:reconcile-b2b-hotels')->assertSuccessful();
            $this->assertSame([...$expectedCalls, 'status'], $calls);
        }
        if ($terminal || $endpoint === 'status') {
            $this->assertSame(50000, (int) $this->wallet($company)->wallet_cents);
        }
    }

    public function test_supplier_error_status_keeps_funds_held_for_manual_review(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::FINISH_OK],
            'status' => [['status' => 'error', 'error' => 'book_failed', 'data' => null]]]);

        $this->confirm($token, $bookingId)->assertOk()
            ->assertJson(['status' => 'draft', 'confirmation_state' => 'finish_unknown']);
        $this->assertSame('held', DB::table('rt_financial_reservations')->where('booking_id', $bookingId)->value('state'));
        $this->assertSame(5500, (int) $this->wallet($companyId)->wallet_reserved_cents);
    }

    public function test_expired_prebook_before_any_attempt_reserves_nothing(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $bookingId)->update(['prebook_verified_at' => now()->subMinutes(11)]);
        $this->confirm($token, $bookingId)->assertStatus(410);
        $this->assertNull($this->attemptState($bookingId));
        $this->assertSame(0, (int) $this->wallet($companyId)->wallet_reserved_cents);
    }

    public function test_expiry_after_wallet_reservation_releases_funds_because_finish_was_never_sent(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        app(\App\Services\Hotels\RateHawkBookingOrchestrator::class)->prepare($bookingId);
        $this->assertSame(5500, (int) $this->wallet($companyId)->wallet_reserved_cents);
        DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $bookingId)->update(['prebook_verified_at' => now()->subMinutes(11)]);

        $this->confirm($token, $bookingId)->assertStatus(410);
        $this->assertSame('abandoned', $this->attemptState($bookingId));
        $this->assertSame('failed', DB::table('rt_bookings')->where('id', $bookingId)->value('status'));
        $this->assertSame('released', DB::table('rt_financial_reservations')->where('booking_id', $bookingId)->value('state'));
        $this->assertSame(0, (int) $this->wallet($companyId)->wallet_reserved_cents);
        $this->assertSame(50000, (int) $this->wallet($companyId)->wallet_cents);
    }

    public function test_expiry_after_form_creation_releases_funds(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        // Funds held and a booking form exists, but Finish was never claimed when the prebook expired.
        app(\App\Services\Hotels\RateHawkBookingOrchestrator::class)->prepare($bookingId);
        DB::table('rt_supplier_booking_attempts')->where('booking_id', $bookingId)->update(['state' => 'form_ready']);
        DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $bookingId)->update(['prebook_verified_at' => now()->subMinutes(11)]);

        $this->forbidSupplier();
        $this->confirm($token, $bookingId)->assertStatus(410);
        $this->assertSame('abandoned', $this->attemptState($bookingId));
        $this->assertSame(0, (int) $this->wallet($companyId)->wallet_reserved_cents);
    }

    public function test_expiry_never_releases_funds_once_finish_outcome_is_uncertain(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        app(\App\Services\Hotels\RateHawkBookingOrchestrator::class)->prepare($bookingId);
        DB::table('rt_supplier_booking_attempts')->where('booking_id', $bookingId)->update(['state' => 'finish_unknown']);
        DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $bookingId)->update(['prebook_verified_at' => now()->subMinutes(11)]);
        $this->fakeSupplier(['status' => [self::PROCESSING]]);

        // Uncertain state: reconcile only (status lookup); never abandon or release.
        $this->confirm($token, $bookingId)->assertOk()->assertJsonPath('confirmation_state', 'processing');
        $this->assertSame('held', DB::table('rt_financial_reservations')->where('booking_id', $bookingId)->value('state'));
        $this->assertSame(5500, (int) $this->wallet($companyId)->wallet_reserved_cents);
    }

    public function test_form_deposit_differing_from_verified_price_is_never_finished(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $client = \Mockery::mock(RateHawkClient::class);
        $client->shouldReceive('post')->once()->withArgs(fn (string $path) => str_ends_with($path, '/booking/form/'))
            ->andReturnUsing(fn (string $path, array $payload) => ['status' => 'ok', 'error' => null, 'data' => [
                'order_id' => 555002, 'partner_order_id' => $payload['partner_order_id'],
                'payment_types' => [['type' => 'deposit', 'amount' => '43.00', 'currency_code' => 'USD', 'is_need_credit_card_data' => false]],
            ]]);
        $this->app->instance(RateHawkClient::class, $client);

        $this->confirm($token, $bookingId)->assertStatus(409);
        $this->assertSame('form_ready', $this->attemptState($bookingId));
        $this->assertSame('held', DB::table('rt_financial_reservations')->where('booking_id', $bookingId)->value('state'));
    }

    public function test_legacy_draft_without_booking_context_is_rejected_without_money_or_supplier(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $bookingId)->delete();
        $this->confirm($token, $bookingId)->assertStatus(409);
        $this->assertNull($this->attemptState($bookingId));
        $this->assertSame(0, (int) $this->wallet($companyId)->wallet_reserved_cents);
    }

    public function test_concurrent_confirmation_is_rejected_while_another_holds_the_lock(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $lock = Cache::lock('b2b-confirm:' . $bookingId, 300);
        $this->assertTrue($lock->get());
        try {
            $this->confirm($token, $bookingId)->assertStatus(409);
        } finally {
            $lock->release();
        }
        $this->assertNull($this->attemptState($bookingId));
    }

    public function test_sandbox_only_and_explicit_price_acceptance(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);
        $this->confirm($token, $bookingId, [])->assertUnprocessable()->assertJsonValidationErrors('accept_price');
        config(['services.ratehawk.allow_sandbox_finish' => false]);
        $this->confirm($token, $bookingId)->assertForbidden();
        config(['services.ratehawk.allow_sandbox_finish' => true, 'services.ratehawk.environment' => 'production']);
        $this->confirm($token, $bookingId)->assertForbidden();
        $this->assertNull($this->attemptState($bookingId));
    }

    public function test_authentication_company_isolation_and_permissions(): void
    {
        $companyId = $this->company();
        [$user, $token] = $this->member($companyId);
        $bookingId = $this->createDraft($user, $token, $companyId);

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->postJson("/api/v1/b2b/bookings/{$bookingId}/confirm", ['accept_price' => true])->assertUnauthorized();
        $this->withoutToken()->getJson("/api/v1/b2b/bookings/{$bookingId}/status")->assertUnauthorized();

        [, $otherToken] = $this->member($this->company());
        $this->confirm($otherToken, $bookingId)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->getJson("/api/v1/b2b/bookings/{$bookingId}/status")->assertNotFound();

        [, $noAccess] = $this->member($companyId, 'company_employee', []);
        $this->confirm($noAccess, $bookingId)->assertForbidden();
        $this->assertNull($this->attemptState($bookingId));
    }

    /**
     * Documents CURRENT behaviour (pending a business decision): any member of the same
     * company holding bookings.create may confirm a colleague's draft and spend the
     * company wallet; status is company-wide for bookings.view.
     */
    public function test_current_policy_same_company_colleague_can_view_status_and_confirm(): void
    {
        $companyId = $this->company();
        [$owner, $ownerToken] = $this->member($companyId);
        $bookingId = $this->createDraft($owner, $ownerToken, $companyId);
        [, $colleagueToken] = $this->member($companyId, 'company_employee');

        $this->withToken($colleagueToken)->getJson("/api/v1/b2b/bookings/{$bookingId}/status")->assertOk();
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [self::FINISH_OK], 'status' => [self::OK_STATUS]]);
        $this->confirm($colleagueToken, $bookingId)->assertOk()->assertJsonPath('status', 'confirmed');
    }

    // ------------------------------------------------- employee booking lists

    public function test_my_bookings_and_my_incomplete_are_employee_scoped(): void
    {
        $companyId = $this->company();
        [$alice, $aliceToken] = $this->member($companyId);
        [$bob, $bobToken] = $this->member($companyId);
        $aliceBooking = $this->createDraft($alice, $aliceToken, $companyId);
        $bobBooking = $this->createDraft($bob, $bobToken, $companyId);

        $this->app['auth']->forgetGuards();
        $mine = $this->withToken($aliceToken)->getJson('/api/v1/b2b/bookings/my-bookings')->assertOk();
        $this->assertSame([$aliceBooking], array_column($mine->json('data'), 'booking_id'));
        $this->assertSame(['booking_id', 'booking_no', 'order_no', 'service_type', 'status', 'currency', 'customer_total',
            'check_in', 'check_out', 'rooms_count', 'customer', 'created_at', 'updated_at', 'confirmation_state',
            'confirmed_at', 'can_resume_draft', 'payment'], array_keys($mine->json('data.0')));
        $this->assertTrue($mine->json('data.0.can_resume_draft'));
        $this->assertNoInternalData($mine->getContent());

        $this->app['auth']->forgetGuards();
        $incomplete = $this->withToken($bobToken)->getJson('/api/v1/b2b/bookings/my-incomplete')->assertOk();
        $this->assertSame([$bobBooking], array_column($incomplete->json('data'), 'booking_id'));
        DB::table('rt_bookings')->where('id', $bobBooking)->update(['status' => 'confirmed', 'confirmed_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->assertSame([], $this->withToken($bobToken)->getJson('/api/v1/b2b/bookings/my-incomplete')->assertOk()->json('data'));
        $this->app['auth']->forgetGuards();
        $this->withToken($bobToken)->getJson('/api/v1/b2b/bookings/my-incomplete?status=confirmed')->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->withToken($bobToken)->getJson('/api/v1/b2b/bookings/my-bookings?per_page=101')->assertUnprocessable();
    }

    private function assertNoInternalData(string $json): void
    {
        foreach (['supplier_cost', 'admin_markup', 'company_markup', 'approved_total', 'p-fixture', 'h-fixture',
            'agent@example.com', '+201000000001', 'encrypted', 'test-api-key', 'partner_order_id', 'request_hash'] as $secret) {
            $this->assertStringNotContainsString($secret, $json, "Response leaked {$secret}");
        }
    }
}
