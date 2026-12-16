<?php

namespace App\Services\Bookings\Deferred;

use App\Exceptions\DeferredPaymentException;
use App\Modules\Bookings\Models\Booking;
use App\Services\Bookings\B2BBookingRefundService;
use App\Services\Bookings\B2BConfirmationInvoice;
use App\Services\Bookings\RoyalCancellationPolicy;
use App\Services\Bookings\RoyalInternalBookingMail;
use App\Services\Finance\B2BWalletReservationService;
use App\Services\Loyalty\B2BLoyaltyService;
use App\Support\DatabaseClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pay later: the accepted price, currency and Royal deadline are frozen, nothing is held or debited until
 * an explicit Pay, and payment closes for good at the deadline or when any cancellation starts.
 *
 * Lock order everywhere: booking, source rows (offline / cancellation request), deferred row, then the
 * existing company -> wallet -> inventory order. The booking lock alone serializes Pay, expiry and cancel.
 */
final class DeferredPayments
{
    /** Minimum time before the Royal deadline whenever eligibility is checked. */
    public const MINIMUM_WINDOW_SECONDS = 3600;

    public const CONFIRMED_MAIL = 'booking.confirmed_unpaid';

    public function __construct(
        private readonly DatabaseClock $clock,
        private readonly B2BWalletReservationService $wallet,
        private readonly B2BBookingRefundService $captures,
        private readonly DeferredPaymentOutbox $outbox,
    ) {}

    /** A pay later booking without a completed payment (also after expiry or cancellation). */
    public static function unpaid(string $bookingId): bool
    {
        return DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->where('state', '<>', 'paid')->exists();
    }

    public static function exists(string $bookingId): bool
    {
        return DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->exists();
    }

    /** Removes unpaid pay later bookings from document, loyalty or delivery queries. */
    public static function excludeUnpaid($query, string $bookingColumn)
    {
        return $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('rt_booking_deferred_payments as dp')
            ->whereColumn('dp.booking_id', $bookingColumn)->where('dp.state', '<>', 'paid'));
    }

    /** Invoice and voucher guard: a pay later booking needs its recorded payment and matching wallet capture. */
    public function assertDocumentsAllowed(object $booking): void
    {
        $state = DB::table('rt_booking_deferred_payments')->where('booking_id', $booking->id)->value('state');
        if ($state !== null && ($state !== 'paid' || $this->captures->paid($booking) === null)) {
            throw DeferredPaymentException::documentUnavailable();
        }
    }

    /** Indicative options for a quote; acceptance and commitment always verify again. */
    public function options(string $source, array $policy, string $currency): array
    {
        $options = [['mode' => 'pay_now', 'deadline_at' => null]];
        $evidence = $this->gate($source) ? $this->eligible($source, $policy, $currency) : null;
        if ($evidence !== null) {
            $options[] = ['mode' => 'pay_later', 'deadline_at' => self::iso($evidence['royal_deadline'])];
        }

        return $options;
    }

    /** Freezes price and terms. Call inside the transaction that creates the booking and its approved price. */
    public function accept(string $bookingId, int $userId, string $source, array $policy): void
    {
        $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
        $currency = trim($booking->currency);
        $evidence = $this->gate($source) && $currency === 'USD' ? $this->eligible($source, $policy, $currency) : null;
        $price = DB::table('rt_booking_price_snapshots')->where('booking_id', $bookingId)->whereNotNull('approved_at')->orderBy('version')->first();
        $amount = self::minor((string) $booking->approved_total);
        if ($evidence === null || $amount === null || $price === null || trim($price->currency) !== $currency
            || bccomp((string) $price->customer_total, (string) $booking->approved_total, 6) !== 0) {
            throw DeferredPaymentException::unavailable();
        }
        $now = $this->clock->now();
        DB::table('rt_booking_deferred_payments')->insert([
            'booking_id' => $bookingId, 'amount_minor' => $amount, 'currency' => $currency, 'price_snapshot_id' => $price->id,
            'deadline_at' => self::stored($evidence['royal_deadline']), 'supplier_deadline_at' => self::stored($evidence['supplier_deadline']),
            'policy_verified_at' => self::stored($now), 'policy_fingerprint' => $evidence['fingerprint'],
            'policy_evidence' => json_encode(['source' => $source, 'policy' => json_decode($policy['supplier_policy'] ?? 'null', true)], JSON_THROW_ON_ERROR),
            'accepted_at' => self::stored($now), 'accepted_by' => $userId, 'state' => 'unpaid', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Last check before Royal commits to the supplier or hotel. No-op for Pay now bookings. The caller holds
     * the booking lock. $policy is the current source evidence; it must equal the accepted terms exactly.
     */
    public function assertCommittable(string $bookingId, string $source, array $policy): void
    {
        $row = $this->locked($bookingId);
        if ($row === null) {
            return;
        }
        if ($row->state === 'expired') {
            throw DeferredPaymentException::windowExpired();
        }
        if ($row->state !== 'unpaid' || $row->review_reason !== null || ! $this->gate($source)) {
            throw DeferredPaymentException::unavailable();
        }
        $booking = DB::table('rt_bookings')->where('id', $bookingId)->firstOrFail();
        if (self::minor((string) $booking->approved_total) !== (int) $row->amount_minor || trim($booking->currency) !== trim($row->currency)) {
            throw DeferredPaymentException::termsChanged();
        }
        $now = $this->clock->now();
        $evidence = RoyalCancellationPolicy::freeCancellationEvidence($policy, trim($row->currency), $now, $source === 'ratehawk');
        if ($evidence === null) {
            throw DeferredPaymentException::unavailable();
        }
        if (! hash_equals($row->policy_fingerprint, $evidence['fingerprint'])) {
            throw DeferredPaymentException::termsChanged();
        }
        if (! self::windowOpen($now, self::time($row->deadline_at))) {
            throw DeferredPaymentException::unavailable();
        }
    }

    /** Explicit Pay. Replays return the recorded payment; every refusal leaves wallet and booking unchanged. */
    public function pay(string $bookingId, int $userId): array
    {
        $paid = DB::transaction(function () use ($bookingId, $userId): bool {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $row = $this->locked($bookingId);
            if ($row === null) {
                throw DeferredPaymentException::notPayable('This booking uses immediate payment.');
            }
            if ($row->state === 'paid') {
                return false;
            }
            if ($row->state === 'expired') {
                throw DeferredPaymentException::windowExpired();
            }
            if ($row->state !== 'unpaid') {
                throw DeferredPaymentException::notPayable('Payment is closed for this booking.');
            }
            if ($row->review_reason !== null) {
                throw DeferredPaymentException::notPayable('Royal is reviewing this booking. Payment is paused.');
            }
            $deadline = self::time($row->deadline_at);
            $paidAt = null;
            $open = function () use ($deadline, &$paidAt): void {
                $paidAt = $this->clock->now();
                if ($paidAt->gte($deadline)) {
                    throw DeferredPaymentException::windowExpired();
                }
            };
            $open();
            $offline = $booking->source === 'offline';
            if ($booking->status !== 'confirmed' || $booking->confirmed_at === null
                || DB::table('rt_cancellation_requests')->where('booking_id', $bookingId)->exists()
                || ($offline && DB::table('rt_offline_bookings')->where('booking_id', $bookingId)->whereNotNull('cancellation')->exists())) {
                throw DeferredPaymentException::notPayable();
            }
            // The deadline is read again once the wallet locks are held: waiting must not extend the window.
            $this->wallet->payConfirmed($bookingId, (int) $row->amount_minor, $userId, $open);
            DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)
                ->update(['state' => 'paid', 'paid_at' => self::stored($paidAt), 'paid_by' => $userId, 'updated_at' => now()]);
            if ($offline) {
                DB::table('rt_offline_bookings')->where('booking_id', $bookingId)->update(['payment' => 'captured', 'updated_at' => now()]);
            }
            $this->outbox->suppress($bookingId, self::CONFIRMED_MAIL);
            app(B2BConfirmationInvoice::class)->record($booking);
            app(B2BLoyaltyService::class)->earn($bookingId);
            DB::afterCommit(function () use ($bookingId, $offline): void {
                app(B2BConfirmationInvoice::class)->deliver($bookingId);
                if (! $offline) {
                    app(RoyalInternalBookingMail::class)->send($bookingId);
                }
            });

            return true;
        }, 3);

        return ['booking_id' => $bookingId, 'payment' => $this->project($bookingId, $userId), 'replayed' => ! $paid];
    }

    /**
     * Closes an unpaid obligation ("expired" at the deadline, "void" for any earlier cancellation or failure).
     * Call with the booking locked. Returns false when payment already completed or was already closed.
     */
    public function close(string $bookingId, string $state, string $reason, ?string $releaseState, ?string $requestId = null): bool
    {
        $row = $this->locked($bookingId);
        if ($row === null || $row->state !== 'unpaid') {
            return false;
        }
        DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->update([
            'state' => $state, 'closed_at' => self::stored($this->clock->now()), 'closed_reason' => $reason,
            'release_state' => $releaseState, 'cancellation_request_id' => $requestId,
            'attempts' => 0, 'next_attempt_at' => null, 'updated_at' => now(),
        ]);
        $this->outbox->suppress($bookingId, self::CONFIRMED_MAIL);

        return true;
    }

    /** Royal verified that the accepted terms still hold: payment reopens until the unchanged deadline. */
    public function resumeAfterReview(string $bookingId, int $actor, string $reason): void
    {
        DB::transaction(function () use ($bookingId, $actor, $reason): void {
            $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            $row = $this->locked($bookingId);
            if ($row === null || $row->state !== 'unpaid' || $row->review_reason === null || $booking->status !== 'confirmed') {
                throw DeferredPaymentException::notPayable('No payment review is open for this booking.');
            }
            if ($this->clock->now()->gte(self::time($row->deadline_at))) {
                throw DeferredPaymentException::windowExpired();
            }
            $this->progress($bookingId, ['review_reason' => null]);
            DB::table('rt_audit_events')->insert(['actor_user_id' => $actor, 'action' => 'booking.deferred_payment_review_resolved',
                'entity_type' => 'booking', 'entity_id' => $bookingId, 'occurred_at' => now(),
                'metadata' => json_encode(['review' => $row->review_reason, 'reason' => $reason], JSON_THROW_ON_ERROR)]);
            $this->outbox->confirmedUnpaid($bookingId);
        });
    }

    public function progress(string $bookingId, array $values): void
    {
        DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->update($values + ['updated_at' => now()]);
    }

    public function locked(string $bookingId): ?object
    {
        return DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->lockForUpdate()->first();
    }

    public function now(): CarbonImmutable
    {
        return $this->clock->now();
    }

    public function project(string $bookingId, ?int $viewer = null): array
    {
        return $this->projectMany([$bookingId], $viewer)[$bookingId];
    }

    /**
     * Public payment object per booking, from recorded evidence only. can_pay is true only for the creator.
     *
     * @param  list<string>  $bookingIds
     * @return array<string, array>
     */
    public function projectMany(array $bookingIds, ?int $viewer = null): array
    {
        if ($bookingIds === []) {
            return [];
        }
        $bookings = DB::table('rt_bookings as b')->join('rt_orders as o', 'o.id', '=', 'b.order_id')
            ->leftJoin('rt_offline_bookings as f', 'f.booking_id', '=', 'b.id')->whereIn('b.id', $bookingIds)
            ->select('b.id', 'b.status', 'b.currency', 'b.approved_total', 'b.confirmed_at', 'o.created_by', 'f.cancellation as offline_cancellation')
            ->selectRaw('EXISTS (SELECT 1 FROM rt_cancellation_requests c WHERE c.booking_id = b.id) AS cancelling')
            ->selectRaw("EXISTS (SELECT 1 FROM rt_invoices i JOIN rt_invoice_lines l ON l.invoice_id = i.id AND l.booking_id = b.id
                WHERE i.order_id = b.order_id AND i.company_id = b.company_id AND i.invoice_no = 'INV-' || b.booking_no
                AND i.status = 'issued' AND i.issued_at IS NOT NULL) AS invoiced")
            ->get()->keyBy('id');
        $deferred = DB::table('rt_booking_deferred_payments')->whereIn('booking_id', $bookingIds)->get()->keyBy('booking_id');
        $holds = DB::table('rt_financial_reservations')->whereIn('booking_id', $bookingIds)->get(['booking_id', 'state'])->groupBy('booking_id');
        $captures = DB::table('rt_b2b_finance_entries')->where('type', 'wallet_booking_capture')
            ->whereIn('reference', array_map(fn ($id) => "booking:$id:wallet:capture", $bookingIds))->pluck('created_at', 'reference');
        $now = $this->clock->now();
        $result = [];
        foreach ($bookings as $id => $b) {
            $row = $deferred[$id] ?? null;
            $hold = ($holds[$id] ?? collect())->count() === 1 ? $holds[$id][0]->state : null;
            $capturedAt = $captures["booking:$id:wallet:capture"] ?? null;
            if ($row !== null) {
                $due = $now->gte(self::time($row->deadline_at));
                $status = $row->state === 'unpaid' && $due ? 'expired' : $row->state;
                $canPay = $status === 'unpaid' && $row->review_reason === null && $b->status === 'confirmed' && $b->confirmed_at !== null
                    && ! $b->cancelling && $b->offline_cancellation === null && $viewer !== null && (int) $b->created_by === $viewer;
                $paidAt = $row->paid_at;
            } else {
                $status = match (true) {
                    $hold === 'captured' && $capturedAt !== null => 'paid',
                    $hold === 'held' => 'held',
                    $hold === 'released' => 'void',
                    $hold === null && ($holds[$id] ?? collect())->isEmpty() && $capturedAt === null => match ($b->status) {
                        'draft' => 'unpaid',
                        'failed', 'cancelled', 'archived' => 'void',
                        default => 'unknown',
                    },
                    default => 'unknown',
                };
                $canPay = false;
                $paidAt = $status === 'paid' ? $capturedAt : null;
            }
            $documents = $b->invoiced && ($row === null || $row->state === 'paid');
            $result[$id] = [
                'mode' => $row === null ? 'pay_now' : 'pay_later',
                'status' => $status,
                'amount_minor' => $row === null ? self::minor((string) $b->approved_total) : (int) $row->amount_minor,
                'currency' => trim($row->currency ?? $b->currency),
                'deadline_at' => $row === null ? null : self::iso(self::time($row->deadline_at)),
                'paid_at' => $paidAt === null ? null : self::iso(self::time($paidAt)),
                'can_pay' => $canPay,
                'under_review' => $row !== null && $row->state === 'unpaid' && $row->review_reason !== null,
                // Distinguishes "Cancellation under verification" from a verified final cancellation.
                'cancellation_state' => match (true) {
                    $row === null || $row->state === 'paid' || $status === 'unpaid' => null,
                    $row->release_state === 'completed' => 'completed',
                    default => 'under_verification',
                },
                'documents' => [
                    'invoice_available' => $documents && in_array($b->status, ['confirmed', 'completed', 'cancelled'], true),
                    'voucher_available' => $documents && in_array($b->status, ['confirmed', 'completed'], true),
                ],
            ];
        }

        return $result;
    }

    private function gate(string $source): bool
    {
        return config('deferred_payment.'.$source.'_enabled') === true;
    }

    private function eligible(string $source, array $policy, string $currency): ?array
    {
        $now = $this->clock->now();
        $evidence = RoyalCancellationPolicy::freeCancellationEvidence($policy, $currency, $now, $source === 'ratehawk');

        return $evidence !== null && self::windowOpen($now, $evidence['royal_deadline']) ? $evidence : null;
    }

    private static function windowOpen(CarbonImmutable $now, CarbonImmutable $deadline): bool
    {
        return $now->addSeconds(self::MINIMUM_WINDOW_SECONDS)->lte($deadline);
    }

    private static function minor(string $amount): ?int
    {
        if (! preg_match('/^\d{1,12}(?:\.\d{1,2}0*)?$/D', $amount) || bccomp($amount, '0', 6) <= 0) {
            return null;
        }

        return (int) bcmul($amount, '100', 0);
    }

    public static function time(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value)->utc();
    }

    public static function iso(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** Keeps microseconds and the UTC offset; the default query grammar would drop the fraction. */
    public static function stored(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d H:i:s.uP');
    }
}
