<?php

namespace Tests\Feature\B2B;

use App\Services\Bookings\BookingHotelName;
use App\Services\Hotels\HotelCatalogService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

/**
 * The hotel name is stored at draft time (no supplier call) and shown on the confirmation invoice,
 * the voucher and the customer cancellation email, even after the hotel content cache has expired.
 * RateHawk is faked/mocked and all mail is captured by the array transport.
 */
final class BookingHotelNameDocumentsTest extends TestCase
{
    use DatabaseTransactions, B2BBookingApiFixtures;

    private const HID = 123456;
    private const CONTENT_KEY = 'ratehawk:hotel-content:sandbox:en:123456';

    /** @var array<string, list<array>> data the real PDF renders received, per view */
    private array $rendered = ['invoices.booking' => [], 'invoices.voucher' => []];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        $this->supplierId(); // active RATEHAWK supplier row (drafts and the catalogue need it)
        config(['mail.default' => 'array', 'mail.from.address' => 'test@example.test',
            'booking_mail.royal_inbox' => 'accounting@example.test']);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 12:00:00 UTC'));
        foreach (array_keys($this->rendered) as $name) {
            View::composer($name, function ($view) use ($name): void {
                $this->rendered[$name][] = $view->getData()['invoice'];
            });
        }
        $deadline = now()->addHours(49)->toIso8601String();
        Http::preventStrayRequests();
        Http::fake([
            '*/hotel/order/info/' => fn ($request) => Http::response(['status' => 'ok', 'data' => ['orders' => [[
                'partner_data' => ['order_id' => $request['search']['partner_order_ids'][0]],
                'cancellation_info' => ['free_cancellation_before' => $deadline, 'policies' => [
                    ['start_at' => null, 'end_at' => $deadline, 'penalty' => ['amount' => '0.00', 'currency_code' => 'USD']],
                    ['start_at' => $deadline, 'end_at' => null, 'penalty' => ['amount' => '20.00', 'currency_code' => 'USD']],
                ]],
            ]]]]),
            '*/hotel/order/cancel/' => fn () => Http::response(['status' => 'ok', 'data' => [
                'amount_payable' => ['amount' => '0.00', 'currency_code' => 'USD'],
                'amount_refunded' => ['amount' => '42.00', 'currency_code' => 'USD'],
            ]]),
        ]);
    }

    /** Draft → (hook) → confirm (invoice + voucher rendered and emailed) → cancel (customer email). */
    private function bookConfirmCancel(?\Closure $afterDraft = null, ?\Closure $afterConfirm = null): array
    {
        $company = $this->company();
        [$user, $token] = $this->member($company, 'company_admin');
        $review = $this->review($user, $company);
        $booking = (string) $this->withToken($token)->withHeader('Idempotency-Key', 'draft-' . Str::random(20))
            ->postJson('/api/v1/b2b/bookings/draft', $this->draftBody($review))->assertCreated()->json('booking_id');
        $this->app['auth']->forgetGuards();
        if ($afterDraft) {
            $afterDraft($booking);
        }

        $ok = ['status' => 'ok', 'error' => null, 'data' => null];
        $this->fakeSupplier(['form' => ['echo-form'], 'finish' => [$ok], 'status' => [$ok]]);
        $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/confirm", ['accept_price' => true])->assertOk()
            ->assertJsonPath('status', 'confirmed');
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance(\App\Services\Suppliers\RateHawk\RateHawkClient::class);
        $voucherJson = $this->withToken($token)->getJson("/api/v1/b2b/bookings/$booking/voucher")->assertOk()->json('data');

        if ($afterConfirm) {
            $afterConfirm($booking, $company, $token);
        }

        $quote = $this->withToken($token)->postJson("/api/v1/b2b/bookings/$booking/cancellation-preview")->assertOk()->json('data');
        $this->postJson("/api/v1/b2b/bookings/$booking/cancel", ['reason' => 'Test cancellation',
            'preview_token' => $quote['preview_token'], 'accept_cancellation_terms' => true])->assertAccepted();
        $this->travel(3)->minutes();
        $this->artisan('royal:reconcile-cancellations')->assertSuccessful();

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/content/v1/'));
        $messages = Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($mail) => $mail->getOriginalMessage());
        $confirmation = $messages->filter(fn ($m) => str_starts_with($m->getSubject(), 'Royal Travel booking confirmed'));
        $this->assertCount(1, $confirmation);
        $this->assertCount(3, $confirmation->first()->getAttachments(), 'invoice and voucher PDFs attached');
        $cancelled = $messages->filter(fn ($m) => str_starts_with($m->getSubject(), 'Royal Vacation | Booking cancelled |'));
        $this->assertCount(1, $cancelled);
        if ($afterConfirm === null) {
            $this->assertCount(1, $this->rendered['invoices.booking'], 'invoice PDF rendered once');
        }
        $this->assertNotEmpty($this->rendered['invoices.voucher'], 'voucher PDF rendered');

        return [
            'booking' => $booking,
            'stored' => DB::table('rt_hotel_booking_details')->where('booking_id', $booking)->value('hotel_name'),
            'invoice' => $this->rendered['invoices.booking'][0]['hotel_name'] ?? null,
            'voucher_pdf' => $this->rendered['invoices.voucher'][0]['hotel_name'] ?? null,
            'voucher_json' => $voucherJson['hotel_name'] ?? null,
            'cancellation_email' => (string) $cancelled->first()->getHtmlBody(),
        ];
    }

    private function assertHotelEverywhere(array $result, string $name): void
    {
        $this->assertSame($name, $result['invoice'], 'invoice');
        $this->assertSame($name, $result['voucher_pdf'], 'voucher PDF');
        $this->assertSame($name, $result['voucher_json'], 'voucher API');
        $this->assertStringContainsString('<dt>Hotel</dt><dd>' . e($name) . '</dd>', $result['cancellation_email'], 'cancellation email');
    }

    private function catalogue(string $name): void
    {
        $this->assertNotNull(app(HotelCatalogService::class)->persist(self::HID, 'en', ['name' => $name]));
    }

    public function test_hotel_in_local_list_is_stored_at_draft_and_shown_on_all_documents(): void
    {
        $this->catalogue('Catalogue Palace');

        $result = $this->bookConfirmCancel();

        $this->assertSame('Catalogue Palace', $result['stored']);
        $this->assertHotelEverywhere($result, 'Catalogue Palace');
    }

    public function test_hotel_only_in_content_cache_at_draft_still_shows_after_cache_expires(): void
    {
        Cache::put(self::CONTENT_KEY, ['name' => 'Cached Seaside Hotel'], 600);

        // After the draft the hotel is in neither the local list nor the cache (e.g. 24 h TTL expired).
        $result = $this->bookConfirmCancel(function (): void {
            Cache::forget(self::CONTENT_KEY);
        });

        $this->assertSame(0, DB::table('rt_supplier_hotels')->where('external_hotel_id', (string) self::HID)->count());
        $this->assertSame('Cached Seaside Hotel', $result['stored']);
        $this->assertHotelEverywhere($result, 'Cached Seaside Hotel');
    }

    public function test_stored_name_takes_precedence_over_a_later_catalogue_change(): void
    {
        Cache::put(self::CONTENT_KEY, ['name' => 'Name At Booking'], 600);

        $result = $this->bookConfirmCancel(function (): void {
            Cache::forget(self::CONTENT_KEY);
            $this->catalogue('Renamed Later');
        });

        $this->assertHotelEverywhere($result, 'Name At Booking');
    }

    public function test_older_booking_with_empty_column_uses_the_existing_lookup(): void
    {
        $this->catalogue('Fallback Catalogue Hotel');

        $result = $this->bookConfirmCancel(function (string $booking): void {
            DB::table('rt_hotel_booking_details')->where('booking_id', $booking)->update(['hotel_name' => null]);
        });

        $this->assertNull($result['stored']);
        $this->assertHotelEverywhere($result, 'Fallback Catalogue Hotel');
    }

    public function test_older_booking_with_nothing_known_keeps_current_fallbacks(): void
    {
        $result = $this->bookConfirmCancel();

        $this->assertNull($result['stored'], 'nothing to capture without a supplier call');
        $this->assertNull($result['invoice']);
        $this->assertNull($result['voucher_json']);
        $this->assertStringNotContainsString('<dt>Hotel</dt>', $result['cancellation_email']);
    }

    public function test_company_rename_updates_confirmation_attachments_downloads_and_cancellation(): void
    {
        $result = $this->bookConfirmCancel(function (string $booking): void {
            $company = DB::table('rt_bookings')->where('id', $booking)->value('company_id');
            DB::table('rt_companies')->where('id', $company)->update(['display_name' => 'Confirmation Brand']);
        }, function (string $booking, string $company, string $token): void {
            $companyRow = DB::table('rt_companies')->where('id', $company)->first();
            $url = "/api/v1/b2b/bookings/$booking";
            $before = $this->withToken($token)->getJson("$url/invoice")->assertOk()
                ->assertJsonPath('data.company_name', 'Confirmation Brand')->json('data');
            $this->assertSame('Confirmation Brand', $this->rendered['invoices.booking'][0]['company_name']);
            $this->assertSame('Confirmation Brand', $this->rendered['invoices.voucher'][0]['company_name']);
            $wallet = DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->first();
            $ledger = DB::table('rt_b2b_finance_entries')->where('company_id', $company)->get()->all();

            foreach (['', null, '  ', 'Updated Brand'] as $name) {
                if ($name === 'Updated Brand') {
                    $this->patchJson('/api/v1/b2b/me', ['display_name' => $name])->assertOk();
                } else {
                    DB::table('rt_companies')->where('id', $company)->update(['display_name' => $name]);
                }
                $expected = trim($name ?? '') === '' ? $companyRow->legal_name : $name;
                $invoice = $this->getJson("$url/invoice")->assertOk()
                    ->assertJsonPath('data.company_name', $expected)
                    ->assertJsonPath('data.branding.company_name', $expected)
                    ->assertJsonPath('data.company_legal_name', $companyRow->legal_name)->json('data');
                $this->assertSame(array_diff_key($before, array_flip(['company_name', 'branding'])),
                    array_diff_key($invoice, array_flip(['company_name', 'branding'])));
                $this->getJson("$url/voucher")->assertOk()->assertJsonPath('data.company_name', $expected)
                    ->assertJsonPath('data.branding.company_name', $expected);
                foreach (['invoice' => 'invoices.booking', 'voucher' => 'invoices.voucher'] as $type => $view) {
                    $pdf = $this->get("$url/$type/download")->assertOk();
                    $this->assertStringStartsWith('%PDF-', $pdf->getContent());
                    $data = end($this->rendered[$view]);
                    $this->assertSame($expected, $data['company_name']);
                    $this->assertStringContainsString(e($expected), view($view, ['invoice' => $data])->render());
                }
            }

            $this->assertEquals($wallet, DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->first());
            $this->assertEquals($ledger, DB::table('rt_b2b_finance_entries')->where('company_id', $company)->get()->all());
            $this->assertSame($companyRow->legal_name, DB::table('rt_companies')->where('id', $company)->value('legal_name'));
            [, $otherToken] = $this->member($this->company(), 'company_admin');
            $this->app['auth']->forgetGuards();
            foreach (['invoice', 'voucher'] as $type) {
                $this->withToken($otherToken)->getJson("$url/$type")->assertNotFound();
                $this->get("$url/$type/download")->assertNotFound();
            }
            $this->app['auth']->forgetGuards();
        });

        $this->assertStringContainsString('<dt>Company</dt><dd>Updated Brand</dd>', $result['cancellation_email']);
    }

    public function test_capture_never_calls_the_supplier_and_tolerates_bad_input(): void
    {
        Http::fake(['*' => fn () => $this->fail('No supplier call is allowed when capturing the hotel name.')]);
        $supplier = $this->supplierId();

        $this->assertNull(BookingHotelName::capture(self::HID, $supplier));
        $this->assertNull(BookingHotelName::capture('not-a-hid', $supplier));
        $this->assertNull(BookingHotelName::capture(null, $supplier));
        Cache::put('ratehawk:hotel-content:sandbox:ar:123456', ['name' => '  فندق   الاختبار '], 600);
        $this->assertSame('فندق الاختبار', BookingHotelName::capture(self::HID, $supplier), 'Arabic-only cache, whitespace normalised');
        Cache::put(self::CONTENT_KEY, ['name' => str_repeat('a', 300)], 600);
        $this->assertSame(255, mb_strlen(BookingHotelName::capture(self::HID, $supplier)));
    }
}
