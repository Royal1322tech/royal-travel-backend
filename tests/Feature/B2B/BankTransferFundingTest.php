<?php

namespace Tests\Feature\B2B;

use App\Models\User;
use App\Services\Finance\BankTransferFunding;
use App\Services\Finance\BankTransferNotices;
use App\Services\Finance\B2BWalletReservationService;
use App\Jobs\ResumeHotelAfterTopup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\B2BBookingApiFixtures;
use Tests\TestCase;

final class BankTransferFundingTest extends TestCase
{
    use DatabaseTransactions, B2BBookingApiFixtures;

    private string $companyId;
    private User $requester;
    private User $finance;
    private string $token;
    private int $bankId;
    private const API = '/api/v1/b2b/wallet-topups';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        config(['bank_transfer.enabled' => true, 'bank_topup.enabled' => false]);
        Bus::fake();
        Mail::fake();
        Storage::fake('local');
        $this->withoutVite();
        $this->companyId = $this->company(0);
        [$this->requester, $this->token] = $this->member($this->companyId, 'company_admin');
        $this->bankId = DB::table('rt_bank_accounts')->insertGetId([
            'bank_name' => 'Synthetic Bank', 'account_name' => 'Synthetic Royal',
            'account_number' => 'TEST-USD', 'iban' => null, 'swift' => 'TESTEGCA',
            'currency' => 'USD', 'is_active' => true, 'details_confirmed' => true,
        ]);
        $this->finance = User::factory()->create();
        DB::table('rt_admin_access')->insert(['user_id' => $this->finance->id, 'is_enabled' => true]);
        $role = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id');
        DB::table('rt_user_roles')->insert(['user_id' => $this->finance->id, 'role_id' => $role]);
        foreach (['wallet_topups.view', 'wallet_topups.manage', 'bank_accounts.manage'] as $code) {
            DB::table('rt_role_permissions')->insertOrIgnore(['role_id' => $role,
                'permission_id' => DB::table('rt_permissions')->where('code', $code)->value('id')]);
        }
    }

    private function asToken(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withToken($token);
    }

    private function createTransfer(array $changes = []): array
    {
        return $this->asToken($this->token)->postJson(self::API.'/instructions', $changes + [
            'bank_account_id' => $this->bankId, 'amount_cents' => 7000,
            'currency' => 'USD', 'request_key' => 'funding-'.Str::random(20),
        ])->assertOk()->json('data');
    }

    private function submitReceipt(string $id, ?UploadedFile $file = null)
    {
        return $this->asToken($this->token)->post(self::API.'/'.$id.'/submit', [
            'accept_terms' => 1, 'receipt' => $file ?? UploadedFile::fake()->image('receipt.png', 100, 100),
        ], ['Accept' => 'application/json']);
    }

    private function approve(string $id, array $data = []): void
    {
        app(BankTransferFunding::class)->review($id, $this->finance, $data + [
            'decision' => 'approve', 'funds_received' => true, 'bank_reference' => 'BANK-TEST-1',
        ]);
    }

    public function test_usd_flow_credit_is_atomic_idempotent_and_never_resumes_booking(): void
    {
        $row = $this->createTransfer();
        $this->assertSame(7000, $row['requested_amount_cents']);
        $this->assertNull($row['verified_amount_cents']);
        $this->assertNull($row['credited_currency']);
        $this->assertNull($row['bank']['iban']);
        $this->assertArrayNotHasKey('client_ip', $row);
        $this->assertArrayNotHasKey('receipt_path', $row);
        $this->submitReceipt($row['id'])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseHas('rt_b2b_finance_accounts', ['company_id' => $this->companyId, 'wallet_cents' => 0]);
        app(BankTransferNotices::class)->pending();
        app(BankTransferNotices::class)->pending();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('rt_b2b_notifications', 0); // Admin payload never enters B2B channels.
        $this->approve($row['id']);
        $this->approve($row['id']);
        app(BankTransferNotices::class)->pending();
        app(BankTransferNotices::class)->pending();
        $this->assertDatabaseHas('rt_b2b_finance_accounts', ['company_id' => $this->companyId, 'wallet_cents' => 7000]);
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', $row['reference'])->count());
        $this->assertSame(1, DB::table('rt_b2b_notifications')->where('type', 'bank_transfer.approved')->count());
        $this->asToken($this->token)->getJson(self::API.'/'.$row['id'])->assertOk()
            ->assertJsonPath('data.credited_amount_cents', 7000)->assertJsonPath('data.credited_currency', 'USD');
        Bus::assertNotDispatched(ResumeHotelAfterTopup::class);
        Bus::assertNotDispatched(ResumeHotelAfterTopup::class);
        Mail::assertNothingSent();
        $this->assertFalse(config('bank_topup.enabled'));
    }

    public function test_same_bank_reference_cannot_credit_a_second_request(): void
    {
        $one = $this->createTransfer();
        $this->submitReceipt($one['id'])->assertOk();
        $this->approve($one['id']);
        $two = $this->createTransfer();
        $this->submitReceipt($two['id'])->assertOk();
        try {
            $this->approve($two['id']);
            $this->fail('A bank reference was credited twice.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertDatabaseHas('rt_wallet_topup_requests', ['id' => $two['id'], 'status' => 'pending']);
        $this->assertDatabaseHas('rt_b2b_finance_accounts', ['company_id' => $this->companyId, 'wallet_cents' => 7000]);
        $this->assertDatabaseCount('rt_b2b_finance_entries', 1);
    }

    public function test_create_retries_snapshot_and_payload_conflict(): void
    {
        $key = 'same-key-'.Str::random(20);
        $first = $this->createTransfer(['request_key' => $key]);
        DB::table('rt_bank_accounts')->where('id', $this->bankId)->update(['account_number' => 'CHANGED']);
        $again = $this->createTransfer(['request_key' => $key]);
        $this->assertSame($first, $again);
        $this->assertSame('TEST-USD', $again['bank']['account_number']);
        $this->asToken($this->token)->postJson(self::API.'/instructions', [
            'bank_account_id' => $this->bankId, 'amount_cents' => 9000, 'currency' => 'USD', 'request_key' => $key,
        ])->assertConflict();
        $this->assertDatabaseCount('rt_wallet_topup_requests', 1);
    }

    public function test_bank_and_wallet_currency_mismatch_and_unconfirmed_details_are_rejected(): void
    {
        DB::table('rt_bank_accounts')->where('id', $this->bankId)->update(['currency' => 'EGP']);
        $this->asToken($this->token)->getJson(self::API.'/bank-accounts')->assertOk()->assertJsonPath('data', []);
        $body = ['bank_account_id' => $this->bankId, 'amount_cents' => 7000, 'currency' => 'USD', 'request_key' => Str::random(20)];
        $this->asToken($this->token)->postJson(self::API.'/instructions', $body)->assertUnprocessable();
        $this->postJson(self::API.'/instructions', ['currency' => 'EGP'] + $body)->assertUnprocessable();
        DB::table('rt_bank_accounts')->where('id', $this->bankId)->update(['currency' => 'USD', 'details_confirmed' => false]);
        $this->postJson(self::API.'/instructions', $body)->assertNotFound();
        $this->assertDatabaseCount('rt_wallet_topup_requests', 0);
    }

    public function test_receipt_content_dimensions_access_and_duplicate_submission(): void
    {
        $row = $this->createTransfer();
        $this->submitReceipt($row['id'], UploadedFile::fake()->createWithContent('fake.png', 'not an image'))->assertUnprocessable();
        $this->submitReceipt($row['id'], UploadedFile::fake()->image('wide.png', 4001, 1))->assertUnprocessable();
        $file = UploadedFile::fake()->image('receipt.png', 100, 100);
        $bytes = file_get_contents($file->getRealPath());
        $this->submitReceipt($row['id'], $file)->assertOk();
        $this->submitReceipt($row['id'], UploadedFile::fake()->createWithContent('retry.png', $bytes))->assertOk();
        $this->submitReceipt($row['id'], UploadedFile::fake()->image('different.png', 110, 110))->assertConflict();
        $this->assertSame(1, DB::table('rt_bank_transfer_events')->where('event', 'submitted')->count());
        $this->get(self::API.'/'.$row['id'].'/receipt')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(self::API.'/'.$row['id'].'/receipt?download=1')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=Receipt-'.$row['reference'].'.png');
    }

    public function test_actual_receipt_formats_and_oversized_image(): void
    {
        foreach (['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'] as $extension => $mime) {
            $row = $this->createTransfer();
            $file = new UploadedFile(base_path('tests/Fixtures/company-logo.'.$extension), 'receipt.'.$extension, $mime, null, true);
            $this->submitReceipt($row['id'], $file)->assertOk();
            $this->get(self::API.'/'.$row['id'].'/receipt')->assertOk()->assertHeader('Content-Type', $mime);
        }
        $row = $this->createTransfer();
        $contents = file_get_contents(base_path('tests/Fixtures/company-logo.png')).str_repeat('x', 6 * 1024 * 1024);
        $this->submitReceipt($row['id'], UploadedFile::fake()->createWithContent('large.png', $contents))->assertUnprocessable();
        $this->assertDatabaseHas('rt_wallet_topup_requests', ['id' => $row['id'], 'status' => 'instructions']);
    }

    public function test_company_and_user_isolation_and_admin_permission(): void
    {
        $row = $this->createTransfer();
        $this->submitReceipt($row['id'])->assertOk();
        foreach ([$this->companyId, $this->company()] as $company) {
            [, $token] = $this->member($company, 'company_admin');
            $this->asToken($token)->getJson(self::API.'/'.$row['id'])->assertNotFound();
            $this->get(self::API.'/'.$row['id'].'/receipt', ['Accept' => 'application/json'])->assertNotFound();
            $this->submitReceipt($row['id'])->assertOk(); // helper returns to original authorized requester
            $this->asToken($token)->post(self::API.'/'.$row['id'].'/submit', [
                'accept_terms' => 1, 'receipt' => UploadedFile::fake()->image('x.png'),
            ], ['Accept' => 'application/json'])->assertNotFound();
        }
        $this->actingAs($this->requester)->withSession(['auth_portal' => 'b2b'])
            ->get('/admin/wallet-topups/'.$row['id'])->assertForbidden();
        $this->get('/admin/wallet-topups/'.$row['id'].'/receipt')->assertForbidden();
    }

    public function test_rejection_and_adjustment_require_reasons_permission_and_preserve_requested_amount(): void
    {
        $row = $this->createTransfer();
        $this->submitReceipt($row['id'])->assertOk();
        $this->actingAs($this->finance)->withSession(['auth_portal' => 'admin']);
        $url = '/admin/wallet-topups/'.$row['id'].'/review';
        $body = ['decision' => 'approve', 'bank_reference' => 'TEST', 'funds_received' => 1, 'verified_amount_cents' => 6000];
        $this->postJson($url, $body)->assertForbidden();
        $role = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id');
        DB::table('rt_role_permissions')->insert(['role_id' => $role,
            'permission_id' => DB::table('rt_permissions')->where('code', 'wallet_topups.adjust')->value('id')]);
        $this->postJson($url, $body)->assertUnprocessable();
        $this->post($url, $body + ['reason' => 'Verified received amount differs'])->assertRedirect();
        $this->assertDatabaseHas('rt_wallet_topup_requests', ['id' => $row['id'], 'amount_cents' => 7000,
            'verified_amount_cents' => 6000, 'credited_amount_cents' => 6000]);
        $other = app(BankTransferFunding::class)->create($this->companyId, $this->requester->id, [
            'bank_account_id' => $this->bankId, 'amount_cents' => 8000, 'currency' => 'USD', 'request_key' => Str::random(20),
        ]);
        app(BankTransferFunding::class)->submit($other->id, $this->companyId, $this->requester->id, UploadedFile::fake()->image('r.png'));
        $this->postJson('/admin/wallet-topups/'.$other->id.'/review', ['decision' => 'reject'])->assertUnprocessable();
        $this->post('/admin/wallet-topups/'.$other->id.'/review', ['decision' => 'reject', 'reason' => 'No funds received'])->assertRedirect();
        $this->assertDatabaseHas('rt_wallet_topup_requests', ['id' => $other->id, 'status' => 'rejected', 'credited_amount_cents' => 0]);
        $this->assertDatabaseHas('rt_b2b_finance_accounts', ['company_id' => $this->companyId, 'wallet_cents' => 6000]);
        app(BankTransferNotices::class)->pending();
        $this->assertSame(1, DB::table('rt_b2b_notifications')->where('type', 'bank_transfer.rejected')->count());
        Bus::assertNotDispatched(ResumeHotelAfterTopup::class);
    }

    public function test_expired_prebook_does_not_expire_paid_funding_or_confirm_booking(): void
    {
        $booking = $this->createDraft($this->requester, $this->token, $this->companyId);
        DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $booking)->update(['prebook_verified_at' => now()->subDays(3)]);
        $before = DB::table('rt_bookings')->where('id', $booking)->first();
        $row = $this->asToken($this->token)->postJson(self::API.'/instructions', [
            'booking_id' => $booking, 'bank_account_id' => $this->bankId, 'request_key' => Str::random(20),
        ])->assertOk()->json('data');
        $this->assertSame((int) bcmul((string) $before->approved_total, '100', 0), $row['requested_amount_cents']);
        $this->postJson(self::API.'/instructions', [
            'booking_id' => $booking, 'bank_account_id' => $this->bankId, 'request_key' => Str::random(20),
            'amount_cents' => 1, 'currency' => 'USD',
        ])->assertUnprocessable();
        try {
            app(B2BWalletReservationService::class)->reserve($booking);
            $this->fail('Wallet unexpectedly sufficient.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('wallet', $e->errors());
        }
        $this->submitReceipt($row['id'])->assertOk();
        $this->travel(10)->days();
        $this->approve($row['id']);
        $this->assertEquals($before, DB::table('rt_bookings')->where('id', $booking)->first());
        $this->assertDatabaseHas('rt_wallet_topup_requests', ['id' => $row['id'], 'expires_at' => null, 'confirmation_state' => null]);
        Bus::assertNotDispatched(ResumeHotelAfterTopup::class);
    }

    public function test_credit_failure_rolls_back_approval_event_and_wallet(): void
    {
        $row = $this->createTransfer();
        $this->submitReceipt($row['id'])->assertOk();
        DB::table('rt_b2b_finance_accounts')->where('company_id', $this->companyId)->update(['wallet_cents' => 900000000000000]);
        try {
            $this->approve($row['id']);
            $this->fail('Credit should exceed wallet limit.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertDatabaseHas('rt_wallet_topup_requests', ['id' => $row['id'], 'status' => 'pending', 'reviewed_at' => null]);
            $this->assertSame(0, DB::table('rt_b2b_finance_entries')->where('reference', $row['reference'])->count());
            $this->assertSame(0, DB::table('rt_bank_transfer_events')->where('event', 'approved')->count());
        }
    }

    public function test_notification_retry_has_no_financial_effect_and_no_admin_broadcast(): void
    {
        $row = $this->createTransfer();
        DB::table('rt_admin_access')->where('user_id', $this->finance->id)->update(['is_enabled' => false]);
        $this->submitReceipt($row['id'])->assertOk();
        app(BankTransferNotices::class)->pending();
        $this->assertDatabaseHas('rt_bank_transfer_events', ['request_id' => $row['id'], 'event' => 'submitted',
            'notified_at' => null, 'notification_error' => 'delivery_pending']);
        DB::table('rt_admin_access')->where('user_id', $this->finance->id)->update(['is_enabled' => true]);
        $this->travel(6)->minutes();
        app(BankTransferNotices::class)->pending();
        app(BankTransferNotices::class)->pending();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('rt_b2b_finance_entries', 0);
        $this->assertDatabaseCount('rt_b2b_notifications', 0);
    }

    public function test_admin_details_and_independent_verification_are_required(): void
    {
        $row = $this->createTransfer();
        $this->submitReceipt($row['id'])->assertOk();
        $this->actingAs($this->finance)->withSession(['auth_portal' => 'admin']);
        $this->get('/admin/wallet-topups?status=pending')->assertOk()->assertSee($row['reference'])->assertSee('Pending finance review: 1');
        $this->get('/admin/wallet-topups/'.$row['id'])->assertOk()
            ->assertSee('Immutable transfer instructions')->assertSee('I independently verified that funds arrived.');
        $this->postJson('/admin/wallet-topups/'.$row['id'].'/review', ['decision' => 'approve', 'bank_reference' => 'TEST'])
            ->assertUnprocessable()->assertJsonValidationErrors(['funds_received']);
        $this->assertDatabaseCount('rt_b2b_finance_entries', 0);
        $this->assertDatabaseHas('rt_wallet_topup_requests', ['id' => $row['id'], 'status' => 'pending']);
    }

    public function test_failed_receipt_storage_keeps_instructions_retryable_without_notifications(): void
    {
        $row = $this->createTransfer();
        $disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        $disk->shouldReceive('delete')->once()->andReturn(true);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        $this->submitReceipt($row['id'])->assertStatus(503);
        $this->assertDatabaseHas('rt_wallet_topup_requests', ['id' => $row['id'], 'status' => 'instructions', 'receipt_path' => null]);
        $this->assertSame(0, DB::table('rt_bank_transfer_events')->where('event', 'submitted')->count());
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_provision_is_idempotent_preserves_supplied_values_and_invalid_swift(): void
    {
        $this->assertFalse(BankTransferFunding::validSwift('Alexecgxxxx'));
        $this->artisan('bank-transfers:provision')->assertExitCode(1);
        $this->assertDatabaseCount('rt_bank_accounts', 1);
        $this->artisan('bank-transfers:provision --apply')->assertSuccessful();
        $this->artisan('bank-transfers:provision --apply')->assertSuccessful();
        $this->assertDatabaseCount('rt_bank_accounts', 3);
        foreach (['USD' => '173006403002', 'EGP' => '173006403001'] as $currency => $number) {
            $this->assertDatabaseHas('rt_bank_accounts', ['currency' => $currency, 'account_number' => $number,
                'bank_name' => 'Bank of Alexandria', 'account_name' => 'royal vacation', 'swift' => 'Alexecgxxxx',
                'iban' => null, 'is_active' => false, 'details_confirmed' => false]);
        }
    }
}
