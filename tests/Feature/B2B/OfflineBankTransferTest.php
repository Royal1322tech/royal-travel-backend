<?php

namespace Tests\Feature\B2B;

use App\Jobs\ResumeHotelAfterTopup;
use App\Models\User;
use App\Services\Finance\BankTopupService;
use App\Services\Offline\OfflineBooking;
use App\Services\Offline\OfflineCatalog;
use App\Services\Pricing\HotelCurrencyQuoteService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\B2BBookingApiFixtures;
use Tests\Support\OfflineFixtures;
use Tests\TestCase;

final class OfflineBankTransferTest extends TestCase
{
    use B2BBookingApiFixtures, DatabaseTransactions, OfflineFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpB2BFixtures();
        config(['bank_topup.enabled' => true]);
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public static function currencies(): array
    {
        return [['USD', '1'], ['EGP', '50.123456789012'], ['SAR', '3.75']];
    }

    #[DataProvider('currencies')]
    public function test_verified_transfer_credits_wallet_then_holds_for_manual_confirmation(string $currency, string $rate): void
    {
        $company = $this->company(0);
        [$user, $token] = $this->member($company, 'company_admin');
        $f = $this->offlineOffer($company);
        if ($currency !== 'USD') {
            DB::table('rt_fx_rates')->insert(['id' => (string) Str::uuid(), 'base_currency' => 'USD', 'quote_currency' => $currency,
                'rate_type' => 'reference', 'rate' => $rate, 'source' => 'test', 'effective_at' => now()->subMinute(), 'expires_at' => now()->addHour(), 'recorded_at' => now()]);
        }
        $quote = app(OfflineCatalog::class)->quote($company, $user->id, $f['input']);
        $body = ['quote_token' => $quote['quote_token'], 'accepted_total_minor' => $quote['total_minor'], 'accepted_policy_version' => $quote['policy_version'],
            'payment_mode' => 'bank_transfer', 'customer' => ['first_name' => 'Synthetic', 'last_name' => 'Customer', 'email' => 'customer@example.test'],
            'contact_email' => 'fixture@example.test', 'contact_phone' => '+20100000000', 'guests' => [
                ['first_name' => 'First', 'last_name' => 'Adult', 'guest_type' => 'adult', 'room_index' => 0, 'is_lead' => true],
                ['first_name' => 'Second', 'last_name' => 'Adult', 'guest_type' => 'adult', 'room_index' => 0, 'is_lead' => false],
                ['first_name' => 'Child', 'last_name' => 'Guest', 'guest_type' => 'child', 'room_index' => 0, 'age' => 8, 'is_lead' => false],
            ]];
        $submissionKey = 'offline-bank-transfer-'.Str::random(20);
        $booking = $this->withToken($token)->withHeader('Idempotency-Key', $submissionKey)
            ->postJson('/api/v1/b2b/offline-bookings', $body)->assertCreated()->assertJsonPath('data.payment_status', 'awaiting_transfer')->json('data.booking_id');
        $this->withToken($token)->withHeader('Idempotency-Key', $submissionKey)
            ->postJson('/api/v1/b2b/offline-bookings', $body)->assertCreated()->assertJsonPath('data.booking_id', $booking);
        $this->withToken($token)->withHeader('Idempotency-Key', $submissionKey)
            ->postJson('/api/v1/b2b/offline-bookings', array_replace($body, ['payment_mode' => 'pay_now']))->assertConflict();
        $this->assertSame(0, DB::table('rt_financial_reservations')->where('booking_id', $booking)->count());
        $this->assertSame(1, (int) DB::table('rt_offline_inventory')->where('room_id', $f['room'])->value('remaining'));
        try {
            app(OfflineBooking::class)->decide($booking, $user->id, ['action' => 'confirm', 'hotel_reference' => 'TEST-REF']);
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
            $this->assertSame('OFFLINE_PAYMENT_NOT_HELD', $e->getMessage());
        }
        $bank = DB::table('rt_bank_accounts')->insertGetId(['bank_name' => 'Synthetic', 'account_name' => 'Synthetic', 'account_number' => 'TEST',
            'iban' => 'TEST', 'currency' => $currency, 'is_active' => true]);
        $amount = HotelCurrencyQuoteService::convertAtRate(bcdiv((string) $quote['total_minor'], '100', 2), $rate);
        $transfer = app(BankTopupService::class)->instructions($company, $user->id, ['bank_account_id' => $bank,
            'booking_id' => $booking, 'currency' => $currency, 'amount_cents' => (int) bcmul($amount, '100', 0), 'request_key' => 'offline-'.Str::random(20)]);
        $this->assertSame($quote['total_minor'], (int) $transfer->wallet_credit_cents);
        $this->withToken($token)->post('/api/v1/b2b/wallet-topups/'.$transfer->id.'/submit', ['accept_price' => '1',
            'receipt' => UploadedFile::fake()->image('receipt.png')])->assertOk();
        $this->assertSame('pending', DB::table('rt_wallet_topup_requests')->where('id', $transfer->id)->value('status'));
        $this->assertSame(0, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_cents'));
        if ($currency === 'USD') {
            $admin = User::factory()->create(['must_change_password' => false]);
            DB::table('rt_admin_access')->insert(['user_id' => $admin->id, 'is_enabled' => true]);
            $role = DB::table('rt_roles')->where('portal', 'admin')->where('code', 'super_admin')->value('id');
            foreach (['wallet_topups.view', 'wallet_topups.manage'] as $permission) {
                DB::table('rt_role_permissions')->insertOrIgnore(['role_id' => $role,
                    'permission_id' => DB::table('rt_permissions')->where('code', $permission)->value('id')]);
            }
            DB::table('rt_user_roles')->insert(['user_id' => $admin->id, 'company_id' => null, 'role_id' => $role]);
            $this->actingAs($admin)->withSession(['auth_portal' => 'admin'])
                ->post('/admin/wallet-topups/'.$transfer->id.'/review', ['decision' => 'approve'])->assertRedirect();
        } else {
            app(BankTopupService::class)->review($transfer->id, $user->id, true, null);
        }
        app(BankTopupService::class)->review($transfer->id, $user->id, true, null);
        (new ResumeHotelAfterTopup($transfer->id))->handle();
        (new ResumeHotelAfterTopup($transfer->id))->handle();
        $this->assertSame('awaiting_royal_confirmation', DB::table('rt_wallet_topup_requests')->where('id', $transfer->id)->value('confirmation_state'));
        $this->assertSame('held', app(OfflineBooking::class)->status($booking)['payment_status']);
        $this->assertSame($quote['total_minor'], (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_cents'));
        $this->assertSame($quote['total_minor'], (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_reserved_cents'));
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', $transfer->reference)->count());
        if ($currency === 'EGP') {
            app(OfflineBooking::class)->decide($booking, $user->id, ['action' => 'reject', 'reason' => 'Hotel unavailable']);
            $this->assertSame('released', app(OfflineBooking::class)->status($booking)['payment_status']);
            $this->assertSame(0, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_reserved_cents'));
            $this->assertSame($quote['total_minor'], (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_cents'));
            $this->assertSame(1, (int) DB::table('rt_offline_inventory')->where('room_id', $f['room'])->value('remaining'));
            Http::assertNothingSent();

            return;
        }
        if ($currency === 'SAR') {
            app(OfflineBooking::class)->cancel($booking, $user->id, 'Changed plans', false);
            $this->assertSame('released', app(OfflineBooking::class)->status($booking)['payment_status']);
            $this->assertSame(0, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_reserved_cents'));
            $this->assertSame($quote['total_minor'], (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_cents'));
            $this->assertSame(1, (int) DB::table('rt_offline_inventory')->where('room_id', $f['room'])->value('remaining'));
            Http::assertNothingSent();

            return;
        }
        app(OfflineBooking::class)->decide($booking, $user->id, ['action' => 'confirm', 'hotel_reference' => 'TEST-REF']);
        $this->assertSame('confirmed', app(OfflineBooking::class)->status($booking)['status']);
        (new ResumeHotelAfterTopup($transfer->id))->handle();
        $this->assertSame('confirmed', DB::table('rt_wallet_topup_requests')->where('id', $transfer->id)->value('confirmation_state'));
        $this->assertSame(0, (int) DB::table('rt_offline_inventory')->where('room_id', $f['room'])->value('remaining'));
        $this->assertSame(0, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_reserved_cents'));
        $this->assertSame(1, DB::table('rt_b2b_finance_entries')->where('reference', "booking:$booking:wallet:capture")->count());
        $this->assertSame(0, DB::table('rt_supplier_booking_attempts')->where('booking_id', $booking)->count());
        if ($currency === 'USD') {
            $offline = app(OfflineBooking::class);
            $offline->cancel($booking, $user->id, 'Cancellation', true, $offline->preview($booking)['preview_token']);
            $decision = ['action' => 'cancel_approve', 'refund_minor' => $quote['total_minor'],
                'reason' => 'Verified full refund', 'evidence' => 'Hotel release verified'];
            $offline->cancelDecision($booking, $user->id, $decision);
            $offline->cancelDecision($booking, $user->id, $decision);
            $this->assertSame('completed', $offline->status($booking)['refund_status']);
            $this->assertSame($quote['total_minor'], (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_cents'));
        }
        Http::assertNothingSent();
    }

    public function test_rejected_transfer_and_approval_after_cancellation_keep_funds_safe(): void
    {
        $company = $this->company(0);
        [$user, $token] = $this->member($company, 'company_admin');
        $f = $this->offlineOffer($company);
        $quote = app(OfflineCatalog::class)->quote($company, $user->id, $f['input']);
        $body = ['quote_token' => $quote['quote_token'], 'accepted_total_minor' => $quote['total_minor'],
            'accepted_policy_version' => $quote['policy_version'], 'payment_mode' => 'bank_transfer',
            'customer' => ['first_name' => 'Synthetic', 'last_name' => 'Customer', 'email' => 'customer@example.test'],
            'contact_email' => 'fixture@example.test', 'contact_phone' => '+20100000000', 'guests' => [
                ['first_name' => 'First', 'last_name' => 'Adult', 'guest_type' => 'adult', 'room_index' => 0, 'is_lead' => true],
                ['first_name' => 'Second', 'last_name' => 'Adult', 'guest_type' => 'adult', 'room_index' => 0, 'is_lead' => false],
                ['first_name' => 'Child', 'last_name' => 'Guest', 'guest_type' => 'child', 'room_index' => 0, 'age' => 8, 'is_lead' => false],
            ]];
        $booking = $this->withToken($token)->withHeader('Idempotency-Key', 'offline-bank-rejection-'.Str::random(20))
            ->postJson('/api/v1/b2b/offline-bookings', $body)->assertCreated()->json('data.booking_id');
        $bank = DB::table('rt_bank_accounts')->insertGetId(['bank_name' => 'Synthetic', 'account_name' => 'Synthetic',
            'account_number' => 'TEST', 'iban' => 'TEST', 'currency' => 'USD', 'is_active' => true]);
        $service = app(BankTopupService::class);
        $first = $service->instructions($company, $user->id, ['bank_account_id' => $bank, 'booking_id' => $booking,
            'currency' => 'USD', 'amount_cents' => $quote['total_minor'], 'request_key' => 'first-'.Str::random(20)]);
        DB::table('rt_wallet_topup_requests')->where('id', $first->id)->update(['status' => 'pending']);
        $service->review($first->id, $user->id, false, 'No verified receipt');
        $this->assertSame(0, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_cents'));
        $this->assertSame('awaiting_transfer', app(OfflineBooking::class)->status($booking)['payment_status']);
        $second = $service->instructions($company, $user->id, ['bank_account_id' => $bank, 'booking_id' => $booking,
            'currency' => 'USD', 'amount_cents' => $quote['total_minor'], 'request_key' => 'second-'.Str::random(20)]);
        Storage::disk('local')->put('bank-transfer-receipts/synthetic.png', 'synthetic receipt');
        DB::table('rt_wallet_topup_requests')->where('id', $second->id)->update(['status' => 'pending', 'receipt_path' => 'bank-transfer-receipts/synthetic.png']);
        DB::table('rt_wallet_topup_requests')->where('id', $second->id)->update(['expires_at' => now()->subMinute()]);
        $third = $service->instructions($company, $user->id, ['bank_account_id' => $bank, 'booking_id' => $booking,
            'currency' => 'USD', 'amount_cents' => $quote['total_minor'], 'request_key' => 'third-'.Str::random(20)]);
        Storage::disk('local')->put('bank-transfer-receipts/third.png', 'synthetic receipt');
        DB::table('rt_wallet_topup_requests')->where('id', $third->id)->update(['status' => 'pending', 'receipt_path' => 'bank-transfer-receipts/third.png']);
        app(OfflineBooking::class)->cancel($booking, $user->id, 'Changed plans', false);
        $service->review($second->id, $user->id, true, null);
        try {
            $service->review($third->id, $user->id, true, null);
            $this->fail('A second linked transfer must not be approved.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        (new ResumeHotelAfterTopup($second->id))->handle();
        $this->assertSame('booking_closed', DB::table('rt_wallet_topup_requests')->where('id', $second->id)->value('confirmation_state'));
        $this->assertSame($quote['total_minor'], (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_cents'));
        $this->assertSame(0, (int) DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('wallet_reserved_cents'));
        $this->assertSame('cancelled', app(OfflineBooking::class)->status($booking)['status']);
        $this->assertSame(1, (int) DB::table('rt_offline_inventory')->where('room_id', $f['room'])->value('remaining'));
        Http::assertNothingSent();
    }
}
