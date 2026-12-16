<?php

namespace App\Services\Bookings\Deferred;

use App\Services\Bookings\BookingCancellationService;
use App\Services\Bookings\RateHawkCancellation;
use App\Services\Bookings\RoyalCancellationPolicy;
use App\Services\Hotels\RateHawkBookingOrchestrator;
use App\Services\Offline\OfflineBooking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Unpaid deadline processing. Every step is a committed claim first, network I/O second, so a restart
 * continues from the stored release_state:
 *
 * awaiting_confirmation  deadline passed while the supplier outcome is unknown; the original attempt is reconciled
 * dispatch_pending       RateHawk cancellation recorded, nothing sent yet
 * requested              a customer/Royal cancellation is already running
 * verifying              sent, refused or unsafe to send: read-only checks and Royal review, never a resend
 * hotel_release          Offline: Royal Operations must verify the hotel release
 * completed              no supplier or hotel commitment remains
 */
final class DeferredPaymentExpiry
{
    public function __construct(
        private readonly DeferredPayments $payments,
        private readonly DeferredPaymentOutbox $outbox,
    ) {}

    public function run(int $limit): array
    {
        $result = ['expired' => 0, 'released' => 0, 'failed' => 0];
        $due = DB::table('rt_booking_deferred_payments')->where('state', 'unpaid')->whereRaw('deadline_at <= clock_timestamp()')
            ->orderBy('deadline_at')->orderBy('booking_id')->limit($limit)->pluck('booking_id');
        foreach ($due as $id) {
            $this->attempt($id, $result, 'expired', fn () => $this->expire($id));
        }
        $open = DB::table('rt_booking_deferred_payments')->whereIn('release_state', ['dispatch_pending', 'requested', 'verifying'])
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderByRaw("CASE release_state WHEN 'dispatch_pending' THEN 0 ELSE 1 END")->orderBy('supplier_deadline_at')
            ->limit($limit)->pluck('booking_id');
        foreach ($open as $id) {
            $this->attempt($id, $result, 'released', fn () => $this->advance($id));
        }
        $unchecked = DB::table('rt_booking_deferred_payments as d')->join('rt_bookings as b', 'b.id', '=', 'd.booking_id')
            ->where('d.state', 'unpaid')->whereNull('d.terms_checked_at')->where('b.status', 'confirmed')->whereNull('b.source')
            ->where(fn ($q) => $q->whereNull('d.next_attempt_at')->orWhere('d.next_attempt_at', '<=', now()))
            ->orderBy('b.confirmed_at')->limit($limit)->pluck('d.booking_id');
        foreach ($unchecked as $id) {
            $this->attempt($id, $result, null, fn () => $this->checkTerms($id));
        }
        $this->remind($limit);
        $this->outbox->deliverPending($limit);

        return $result;
    }

    private function attempt(string $id, array &$result, ?string $counter, callable $work): void
    {
        try {
            if ($work() && $counter !== null) {
                $result[$counter]++;
            }
        } catch (Throwable $error) {
            $result['failed']++;
            Log::warning('Unpaid booking processing deferred.', ['booking_id' => $id, 'error_type' => get_class($error)]);
        }
    }

    /** Blocks Pay and records the source-specific cancellation intent in one transaction. No network I/O. */
    public function expire(string $bookingId): bool
    {
        return DB::transaction(function () use ($bookingId): bool {
            $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            if ($booking->source === 'offline') {
                return app(OfflineBooking::class)->expireUnpaid($bookingId);
            }
            $row = $this->payments->locked($bookingId);
            if ($row === null || $row->state !== 'unpaid' || $this->payments->now()->lt(DeferredPayments::time($row->deadline_at))) {
                return false;
            }
            if ($booking->status === 'confirmed') {
                $request = app(BookingCancellationService::class)->openForExpiry($booking, $row);
                $this->payments->close($bookingId, 'expired', 'payment_deadline', 'dispatch_pending', $request);

                return true;
            }
            $attempt = DB::table('rt_supplier_booking_attempts')->where('booking_id', $bookingId)
                ->where('operation', 'ratehawk_hotel_booking')->value('state');
            if (! in_array($attempt, [null, 'prepared', 'form_unknown', 'form_ready', 'abandoned'], true)) {
                // A supplier booking may exist. Keep the booking state; its reconciliation continues the expiry.
                $this->payments->close($bookingId, 'expired', 'payment_deadline', 'awaiting_confirmation');
                $this->outbox->alert($bookingId, 'confirmation_uncertain');

                return true;
            }
            // Finish was never sent, so no supplier booking can exist.
            $this->payments->close($bookingId, 'expired', 'payment_deadline', 'completed');
            if (in_array($attempt, ['prepared', 'form_ready'], true)) {
                app(RateHawkBookingOrchestrator::class)->abandonBeforeFinish($bookingId);
            } elseif ($attempt === null && $booking->status === 'draft') {
                DB::table('rt_bookings')->where('id', $bookingId)->update(['status' => 'failed', 'updated_at' => now()]);
            }

            return true;
        }, 3);
    }

    /** Supplier confirmation evidence was just stored. Runs inside that transaction. */
    public function confirmed(object $booking): void
    {
        $row = $this->payments->locked($booking->id);
        if ($row === null) {
            return;
        }
        if ($row->state === 'unpaid' && $this->payments->now()->lt(DeferredPayments::time($row->deadline_at))) {
            $this->outbox->confirmedUnpaid($booking->id);

            return;
        }
        if ($row->state === 'unpaid') {
            $this->expire($booking->id);
        } elseif ($row->release_state === 'awaiting_confirmation') {
            // Late confirmation is kept as evidence and goes straight to the unpaid cancellation.
            $fresh = DB::table('rt_bookings')->where('id', $booking->id)->firstOrFail();
            $this->payments->progress($booking->id, ['release_state' => 'dispatch_pending', 'attempts' => 0, 'next_attempt_at' => null,
                'cancellation_request_id' => app(BookingCancellationService::class)->openForExpiry($fresh, $row)]);
        }
    }

    /** Follow-up that needs the supplier. Safe to call right after confirmation; the scheduler repeats it. */
    public function afterConfirmation(string $bookingId): void
    {
        $row = DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->first();
        if ($row === null) {
            return;
        }
        if ($row->state === 'unpaid') {
            $this->checkTerms($bookingId);
            $this->outbox->deliverPending(5);
        } elseif ($row->release_state === 'dispatch_pending') {
            $this->advance($bookingId);
        }
    }

    /** Read-only comparison of the confirmed order terms with the accepted ones. Worse or missing terms pause Pay. */
    public function checkTerms(string $bookingId): bool
    {
        $adapter = app(RateHawkCancellation::class);
        try {
            $policy = RoyalCancellationPolicy::fromSupplier($adapter->info($adapter->partner($bookingId))['cancellation_info'] ?? null);
        } catch (Throwable $error) {
            $this->retryLater($bookingId);
            throw $error;
        }

        return DB::transaction(function () use ($bookingId, $policy): bool {
            DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            $row = $this->payments->locked($bookingId);
            if ($row === null || $row->state !== 'unpaid' || $row->terms_checked_at !== null) {
                return false;
            }
            $evidence = RoyalCancellationPolicy::freeCancellationEvidence($policy, trim($row->currency), $this->payments->now());
            $honoured = $evidence !== null && $evidence['supplier_deadline']->gte(DeferredPayments::time($row->supplier_deadline_at));
            $this->payments->progress($bookingId, ['terms_checked_at' => now(), 'attempts' => 0, 'next_attempt_at' => null,
                'review_reason' => $honoured ? null : 'supplier_terms_changed']);
            if (! $honoured) {
                $this->outbox->suppress($bookingId, DeferredPayments::CONFIRMED_MAIL);
                $this->outbox->alert($bookingId, 'supplier_terms_changed');
            }

            return true;
        });
    }

    private function advance(string $bookingId): bool
    {
        $row = DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->firstOrFail();
        $cancellations = app(BookingCancellationService::class);
        $request = DB::table('rt_cancellation_requests')->where('id', $row->cancellation_request_id)->firstOrFail();
        if ($request->supplier_confirmed_at !== null || $request->status === 'cancelled') {
            $this->payments->progress($bookingId, ['release_state' => 'completed']);

            return true;
        }
        if ($row->release_state === 'requested') {
            if ($this->payments->now()->lt(DeferredPayments::time($row->deadline_at))) {
                $this->payments->progress($bookingId, ['next_attempt_at' => $row->deadline_at]);

                return false;
            }
            // At the Royal deadline an unsent customer request no longer waits for approval or new acceptance.
            $cancellations->escalateAtDeadline($bookingId, $request->id);
            $row = DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->firstOrFail();
        }
        try {
            if ($row->release_state === 'dispatch_pending') {
                return $cancellations->dispatchUnpaid($request->id);
            }
            if ($request->status === 'manual_review') {
                $cancellations->reconcile($request);
            }
            // pending_supplier is already polled by royal:reconcile-cancellations.
            $this->retryLater($bookingId);

            return false;
        } catch (Throwable $error) {
            if ($this->retryLater($bookingId) >= 3 && $row->release_state === 'dispatch_pending') {
                $this->outbox->alert($bookingId, 'supplier_lookup_failed');
            }
            if ($row->release_state === 'dispatch_pending') {
                $cancellations->blockUnsafeDispatch($request->id);
            }
            throw $error;
        }
    }

    /** Bounded backoff: 1, 2, 4 ... 60 minutes. */
    private function retryLater(string $bookingId): int
    {
        $attempts = (int) DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->value('attempts') + 1;
        $this->payments->progress($bookingId, ['attempts' => $attempts,
            'next_attempt_at' => now()->addMinutes(min(60, 2 ** min($attempts - 1, 6)))]);

        return $attempts;
    }

    /** Daily reminder while a supplier or hotel commitment of an unpaid booking is still open. */
    private function remind(int $limit): void
    {
        DB::table('rt_booking_deferred_payments')->whereNotNull('release_state')->where('release_state', '<>', 'completed')
            ->where('closed_at', '<=', now()->subDay())
            ->where(fn ($q) => $q->whereNull('last_alert_at')->orWhere('last_alert_at', '<=', now()->subDay()))
            ->orderBy('closed_at')->limit($limit)->pluck('booking_id')
            ->each(fn ($id) => $this->outbox->alert($id, 'reminder', ':'.now()->toDateString()));
    }
}
