<?php

namespace App\Services\Finance;

use App\Jobs\ResumeHotelAfterTopup;
use App\Services\Bookings\BookingCheckoutQuote;
use App\Services\Bookings\Deferred\DeferredPayments;
use App\Services\Pricing\FxConversionService;
use App\Services\Pricing\FxRateUnavailableException;
use App\Services\Pricing\HotelCurrencyQuoteService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class BankTopupService
{
    public static function enabled(): void
    {
        abort_unless(config('bank_topup.enabled') && ! app()->environment('production') && config('services.ratehawk.environment') === 'sandbox', 403, 'Mock bank transfer disabled.');
    }

    public function instructions(string $company, int $user, array $d): object
    {
        self::enabled();
        $d['currency'] ??= 'USD';
        abort_unless(in_array($d['currency'], ['USD', 'EGP', 'SAR'], true), 422, 'Unsupported currency.');

        return DB::transaction(function () use ($company, $user, $d) {
            DB::table('rt_companies')->where('id', $company)->lockForUpdate()->firstOrFail();
            $q = DB::table('rt_wallet_topup_requests')->where('company_id', $company)->where('user_id', $user)->where('request_key', $d['request_key']);
            if ($old = $q->first()) {
                abort_unless((string) $old->bank_account_id === (string) $d['bank_account_id'] && $old->booking_id === ($d['booking_id'] ?? null) && $old->currency === $d['currency'] && (int) $old->amount_cents === (int) $d['amount_cents'], 409, 'Idempotency key reused.');

                return $old;
            }
            $bank = DB::table('rt_bank_accounts')->where('id', $d['bank_account_id'])->where('is_active', true)->where('currency', $d['currency'])->firstOrFail();
            $expiry = now()->addMinutes(30);
            $usdTotal = null;
            $transfer = bcdiv((string) $d['amount_cents'], '100', 2);
            $rate = null;
            if ($id = $d['booking_id'] ?? null) {
                $b = DB::table('rt_bookings as b')->join('rt_orders as o', 'o.id', '=', 'b.order_id')->where('b.id', $id)->where('b.company_id', $company)->where('o.company_id', $company)->where('o.created_by', $user)->where('b.channel', 'b2b')->where('b.service_type', 'hotel')->whereIn('b.status', ['draft', 'pending'])->where('b.currency', 'USD')->select('b.*')->firstOrFail();
                $offline = $b->source === 'offline';
                abort_unless($offline ? $b->status === 'pending' : $b->status === 'draft', 409, 'Booking cannot accept a linked transfer.');
                if ($offline) {
                    abort_unless(DB::table('rt_offline_bookings')->where('booking_id', $id)->where('payment', 'awaiting_transfer')->exists(), 409, 'Offline booking is not awaiting transfer.');
                    abort_if(DB::table('rt_wallet_topup_requests')->where('booking_id', $id)->where('status', 'approved')->exists(), 409, 'Booking transfer already approved.');
                }
                // Pay later bookings are paid explicitly from the wallet.
                abort_if(DeferredPayments::exists($id), 409, 'Pay later bookings are paid from the wallet. Top up without a booking.');
                if (! $offline) {
                    $offer = DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $id)->where('environment', 'sandbox')->firstOrFail();
                    $expiry = Carbon::parse($offer->prebook_verified_at)->addMinutes(10);
                    abort_unless($expiry->isFuture(), 410, 'Prebook expired.');
                }
                abort_unless($b->approved_total !== null && bccomp((string) $b->approved_total, '0', 6) > 0, 422, 'Invalid approved booking total.');
                $usdTotal = bcdiv((string) $b->approved_total, '1', 2);
                abort_unless(bccomp($usdTotal, (string) $b->approved_total, 6) === 0, 422, 'Invalid approved booking precision.');
                $quote = $offline ? null : BookingCheckoutQuote::find($id);
                if ($quote && $quote->currency === $d['currency']) {
                    // Accept exactly the prebooked local amount, even if live FX has moved.
                    abort_unless(bccomp((string) $quote->wallet_amount_minor, bcmul($usdTotal, '100', 0), 0) === 0, 409, 'Checkout quote no longer matches booking total.');
                    $rate = (string) $quote->exchange_rate;
                    $expected = bcdiv((string) $quote->amount_minor, '100', 2);
                } else {
                    // Preserve existing USD drafts and transfers in a different currency.
                    $rate = self::currentRate($d['currency']);
                    $expected = HotelCurrencyQuoteService::convertAtRate($usdTotal, $rate);
                }
                abort_unless(bccomp($expected, $transfer, 2) === 0, 422, 'Transfer must match approved booking total.');
                abort_if(DB::table('rt_wallet_topup_requests')->where('booking_id', $id)->whereIn('status', ['instructions', 'pending', 'approved'])->where(fn ($q) => $q->where('expires_at', '>', now())->orWhere('status', 'approved'))->exists(), 409, 'Existing transfer request.');
            }
            $rate ??= self::currentRate($d['currency']);
            $usdTotal ??= bcdiv($transfer, $rate, 2);
            $credit = bcmul($usdTotal, '100', 0);
            abort_unless(bccomp($credit, '1', 0) >= 0 && bccomp($credit, '100000000', 0) <= 0, 422, 'Invalid wallet credit.');
            $id = (string) Str::uuid();
            DB::table('rt_wallet_topup_requests')->insert(['id' => $id, 'company_id' => $company, 'user_id' => $user, 'bank_account_id' => $bank->id, 'booking_id' => $d['booking_id'] ?? null, 'amount_cents' => $d['amount_cents'], 'currency' => $d['currency'], 'wallet_credit_cents' => $credit, 'exchange_rate' => $rate, 'reference' => 'WAL-REF-'.strtoupper(Str::random(16)), 'request_key' => $d['request_key'], 'bank_snapshot' => json_encode(['bank_name' => $bank->bank_name, 'account_name' => $bank->account_name, 'account_number' => $bank->account_number, 'iban' => $bank->iban, 'currency' => $d['currency']], JSON_THROW_ON_ERROR), 'status' => 'instructions', 'expires_at' => $expiry, 'created_at' => now(), 'updated_at' => now()]);

            return DB::table('rt_wallet_topup_requests')->where('id', $id)->first();
        }, 3);
    }

    private static function currentRate(string $currency): string
    {
        try {
            return app(FxConversionService::class)->convertUsd('1', $currency)['effective_rate'];
        } catch (FxRateUnavailableException $e) {
            abort(409, 'Exchange rate unavailable.');
        }
    }

    public static function walletCredit(object $r): int
    {
        if ($r->wallet_credit_cents !== null) {
            return (int) $r->wallet_credit_cents;
        }
        abort_unless($r->currency === 'USD', 409, 'Missing locked wallet credit.');

        return (int) $r->amount_cents;
    }

    public function review(string $id, int $actor, bool $approve, ?string $reason): void
    {
        self::enabled();
        DB::transaction(function () use ($id, $actor, $approve, $reason) {
            $r = DB::table('rt_wallet_topup_requests')->where('id', $id)->lockForUpdate()->firstOrFail();
            $target = $approve ? 'approved' : 'rejected';
            if ($r->status === $target) {
                return;
            }
            abort_unless($r->status === 'pending', 409, 'Request already reviewed or not submitted.');
            if ($approve) {
                abort_unless($r->receipt_path && Storage::disk('local')->exists($r->receipt_path), 409, 'Verified transfer requires a stored receipt.');
                if ($r->booking_id && DB::table('rt_bookings')->where('id', $r->booking_id)->where('source', 'offline')->exists()) {
                    DB::table('rt_companies')->where('id', $r->company_id)->lockForUpdate()->firstOrFail();
                    abort_if(DB::table('rt_wallet_topup_requests')->where('booking_id', $r->booking_id)
                        ->where('status', 'approved')->where('id', '!=', $id)->exists(), 409, 'Booking transfer already approved.');
                }
                app(B2BFinanceService::class)->apply($r->company_id, (string) $actor, ['type' => 'wallet_topup', 'amount_cents' => self::walletCredit($r), 'reference' => $r->reference, 'reason' => 'Mock bank transfer '.$r->reference]);
            }
            DB::table('rt_wallet_topup_requests')->where('id', $id)->update(['status' => $target, 'reviewed_by' => $actor, 'reviewed_at' => now(), 'rejection_reason' => $approve ? null : $reason, 'confirmation_state' => $approve && $r->booking_id ? 'queued' : null, 'updated_at' => now()]);
            if ($approve && $r->booking_id) {
                ResumeHotelAfterTopup::dispatch($id)->afterCommit();
            }
        }, 3);
    }
}
