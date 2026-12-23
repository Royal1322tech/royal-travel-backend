<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\SupplierBookingAttempt;
use App\Modules\Bookings\Models\SupplierExternalReference;
use App\Services\Bookings\Deferred\DeferredPaymentExpiry;
use App\Services\Bookings\Deferred\DeferredPayments;
use App\Services\Bookings\RoyalCancellationPolicy;
use App\Services\Finance\B2BWalletReservationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Durable, conservative RateHawk B2B hotel booking workflow.
 * One supplier attempt per booking; uncertain supplier outcomes require reconciliation.
 * Do not call supplier HTTP inside a database transaction.
 */
final class RateHawkBookingOrchestrator
{
    private const OPERATION = 'ratehawk_hotel_booking';

    public function __construct(
        private readonly RateHawkBookingService $rateHawk,
        private readonly B2BWalletReservationService $wallet,
    ) {}

    /**
     * Reserve company funds and persist a stable supplier identifier.
     * Must be called only after server-side price/occupancy/tenant checks.
     */
    public function prepare(string $bookingId, ?RateHawkSandboxScenario $scenario = null): array
    {
        return DB::transaction(function () use ($bookingId, $scenario): array {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $this->assertB2BHotel($booking);

            $existing = $this->attempt($bookingId);
            if ($existing !== null) {
                abort_if($scenario && !$scenario->matches((string) $existing->request_key), 409, 'Supplier attempt already prepared.');
                return $this->snapshot($existing);
            }
            if ($booking->status !== 'draft') {
                throw new RuntimeException('Only draft bookings can be prepared.');
            }
            if (!$booking->supplier_id || $booking->approved_total === null || (float) $booking->approved_total <= 0) {
                throw new RuntimeException('Booking supplier and approved total are required.');
            }

            if (DeferredPayments::exists($bookingId)) {
                // Pay later: nothing is held. Verify the frozen price and terms before any supplier call.
                $this->assertDeferredCommittable($bookingId);
            } else {
                $this->wallet->reserve($bookingId);
            }
            $partnerOrderId = $scenario?->generateOrderId() ?? (string) Str::uuid();
            $attempt = new SupplierBookingAttempt();
            $attempt->id = (string) Str::uuid();
            $attempt->booking_id = $bookingId;
            $attempt->supplier_id = $booking->supplier_id;
            $attempt->operation = self::OPERATION;
            $attempt->attempt_no = 1;
            $attempt->state = 'prepared';
            $attempt->request_key = $partnerOrderId;
            $attempt->started_at = now();
            $attempt->save();
            $this->storeReference($attempt, 'partner_order_id', $partnerOrderId);
            return $this->snapshot($attempt);
        });
    }

    /**
     * The transition to form_unknown is committed BEFORE HTTP, so a timeout
     * cannot cause an automatic replay of the form call.
     */
    public function createForm(string $bookingId, string $prebookHash, string $userIp): array
    {
        $attempt = $this->claim($bookingId, 'prepared', 'form_unknown');
        try {
            $form = $this->rateHawk->createForm((string) $attempt->request_key, $prebookHash, $userIp);
        } catch (Throwable $e) {
            $this->recordError($attempt->id, $e);
            throw new RuntimeException('Booking form outcome uncertain. Reconcile before retrying.', 0, $e);
        }

        DB::transaction(function () use ($attempt, $form): void {
            $locked = SupplierBookingAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($locked->state !== 'form_unknown') {
                throw new RuntimeException('Booking attempt state changed unexpectedly.');
            }
            $this->storeReference($locked, 'ratehawk_order_id', (string) $form['order_id']);
            DB::table('rt_ratehawk_booking_forms')->insert(['attempt_id'=>$locked->id,'response_encrypted'=>\Illuminate\Support\Facades\Crypt::encryptString(json_encode($form, JSON_THROW_ON_ERROR)), 'received_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            $locked->state = 'form_ready';
            $locked->save();
        });
        return $form;
    }

    /**
     * The caller must supply the exact form returned by createForm(), and
     * original occupancy/guest details. The form is not stored by this class.
     * If this process crashes after form creation, manual recovery is required.
     */
    public function startBooking(
        string $bookingId,
        array $bookingForm,
        array $rooms,
        string $contactEmail,
        string $contactPhone,
        ?string $hotelComment = null,
        ?string $resaleAmount = null,
    ): array {
        $special = app(\App\Services\Bookings\BookingSpecialRequests::class);
        $supported = config('services.ratehawk.special_requests_enabled', true);
        $hotelComment = $supported ? ($special->text($bookingId) ?? $hotelComment) : null;
        $this->assertDeferredCommittable($bookingId, $bookingForm);
        // Reject invalid local input before the irreversible supplier-send marker.
        $this->validateFinishInput($bookingId, $bookingForm, $rooms, $contactEmail, $contactPhone, $hotelComment, $resaleAmount);
        return RateHawkBookingPoll::exclusive($bookingId, function () use (
            $bookingId, $bookingForm, $rooms, $contactEmail, $contactPhone, $hotelComment,
            $resaleAmount, $special, $supported
        ): array {
            $attempt = DB::transaction(function () use ($bookingId, $special, $bookingForm) {
                $attempt = $this->claim($bookingId, 'form_ready', 'finish_unknown');
                // Again under the booking lock: expiry or a closed window must win over the Finish claim.
                $this->assertDeferredCommittable($bookingId, $bookingForm);
                $special->submitted($bookingId);
                return $attempt;
            });
            try {
                $result = $this->rateHawk->startBooking(
                    (string) $attempt->request_key,
                    $bookingForm,
                    $rooms,
                    $contactEmail,
                    $contactPhone,
                    $hotelComment,
                    $resaleAmount,
                );
            } catch (Throwable $e) {
                if ($e instanceof RateHawkFinishError && $e->isDefinitive()) {
                    return $this->recordOutcome($attempt, 'failure_received', $e->supplierCode);
                }
                try {
                    $special->followUp($bookingId);
                } catch (Throwable $followUpError) {
                    \Illuminate\Support\Facades\Log::warning('Special request follow-up deferred.', ['booking_id' => $bookingId]);
                }
                $this->recordError($attempt->id, $e);
                throw new RuntimeException('Booking finish outcome uncertain. Check status; never resubmit blindly.', 0, $e);
            }
            try {
                if ($supported) {
                    $special->accepted($bookingId);
                } else {
                    $special->followUp($bookingId, 'unsupported');
                }
            } catch (Throwable $error) {
                \Illuminate\Support\Facades\Log::warning('Special request acceptance requires review.', ['booking_id' => $bookingId]);
            }
            return $result;
        }, startingFinish: true);
    }

    /**
     * Abandon a booking whose supplier Finish was NEVER claimed (attempt prepared or
     * form_ready), e.g. after the prebook expired, and release the held wallet funds.
     * No supplier booking can exist in these states: Finish is only sent after the
     * irreversible finish_unknown marker. Every uncertain state (form_unknown,
     * finish_unknown, processing) is refused and stays held for manual review.
     */
    public function abandonBeforeFinish(string $bookingId): array
    {
        return DB::transaction(function () use ($bookingId): array {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $this->assertB2BHotel($booking);
            $attempt = SupplierBookingAttempt::query()
                ->where('booking_id', $bookingId)->where('operation', self::OPERATION)
                ->lockForUpdate()->first();
            if ($booking->status !== 'draft' || $attempt === null
                || !in_array($attempt->state, ['prepared', 'form_ready'], true)) {
                throw new RuntimeException('Booking cannot be abandoned safely; manual review required.');
            }
            $attempt->state = 'abandoned';
            $attempt->finished_at = now();
            $attempt->save();
            $booking->status = 'failed';
            $booking->save();
            app(DeferredPayments::class)->close($bookingId, 'void', 'booking_failed', 'completed');
            $held = DB::table('rt_financial_reservations')
                ->where('booking_id', $bookingId)->where('state', 'held')->exists();
            if ($held) {
                $this->wallet->release($bookingId);
            }
            \App\Services\Notifications\BusinessNotificationService::booking($booking, 'failed');
            return ['booking_id' => $bookingId, 'status' => 'failed', 'funds_released' => $held];
        });
    }

    /**
     * Safe for repeated calls; only status lookup is repeated, never finish.
     */
    public function reconcile(string $bookingId): array
    {
        return RateHawkBookingPoll::exclusive($bookingId, fn () => $this->reconcileLocked($bookingId));
    }

    private function reconcileLocked(string $bookingId): array
    {
        $attempt = DB::transaction(function () use ($bookingId): SupplierBookingAttempt {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $this->assertB2BHotel($booking);
            $attempt = $this->attempt($bookingId);
            if ($attempt === null || !in_array($attempt->state, ['finish_unknown', 'processing', 'confirmation_received', 'failure_received', 'confirmed', 'failed'], true)) {
                throw new RuntimeException('Booking is not awaiting supplier finish reconciliation.');
            }
            if (in_array($attempt->state, ['finish_unknown', 'processing'], true)
                && !in_array($booking->status, ['draft', 'pending_supplier'], true)) {
                throw new RuntimeException('Booking is no longer awaiting supplier confirmation.');
            }
            return $attempt;
        });

        if ($attempt->state === 'confirmation_received') {
            return $this->settleConfirmation($attempt);
        }
        if ($attempt->state === 'failure_received') {
            return $this->settleFailure($attempt);
        }
        if ($attempt->state === 'failed') {
            return ['status' => 'failed', 'booking_id' => $bookingId];
        }
        if ($attempt->state === 'confirmed') {
            return ['status' => 'ok', 'booking_id' => $bookingId];
        }
        if (!RateHawkBookingPoll::claim($attempt->id)) {
            return ['status' => 'processing', 'booking_id' => $bookingId];
        }
        try {
            $status = $this->rateHawk->checkStatus((string) $attempt->request_key);
        } catch (Throwable $e) {
            $this->recordError($attempt->id, $e);
            return ['status' => 'unknown', 'booking_id' => $bookingId];
        }

        if ($status['status'] === 'ok') {
            return $this->recordOutcome($attempt, 'confirmation_received');
        }

        if ($status['status'] === 'processing' || $status['status'] === '3ds') {
            DB::transaction(function () use ($attempt): void {
                $locked = SupplierBookingAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
                if (in_array($locked->state, ['finish_unknown', 'processing'], true)) {
                    $locked->state = 'processing';
                    $locked->save();
                }
            });
            return ['status' => $status['status'], 'booking_id' => $bookingId];
        }

        $code = $status['error'];
        if (RateHawkBookingPoll::definitiveStatusError($code)) {
            return $this->recordOutcome($attempt, 'failure_received', $code);
        }
        $this->recordError($attempt->id, $code);
        return ['status' => match ($code) {
            'timeout', 'unknown' => 'unknown',
            default => 'supplier_error_review',
        }, 'booking_id' => $bookingId];
    }

    private function settleConfirmation(SupplierBookingAttempt $attempt): array
    {
        $bookingId = $attempt->booking_id;
        DB::transaction(function () use ($bookingId, $attempt): void {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $locked = SupplierBookingAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($locked->state === 'confirmed') {
                return;
            }
            if ($locked->state !== 'confirmation_received') {
                throw new RuntimeException('Unexpected attempt state during confirmation.');
            }
            if (!in_array($booking->status, ['draft', 'pending_supplier'], true)) {
                throw new RuntimeException('Unexpected booking status during confirmation.');
            }
            $booking->status = 'confirmed';
            $booking->confirmed_at = now();
            $booking->save();
            $deferred = DeferredPayments::exists($bookingId);
            if (!$deferred) {
                $this->wallet->capture($bookingId);
                app(\App\Services\Loyalty\B2BLoyaltyService::class)->earn($bookingId);
            }
            $locked->state = 'confirmed';
            $locked->finished_at = now();
            $locked->save();
            \App\Services\Notifications\BusinessNotificationService::booking($booking, 'confirmed');

            if ($deferred) {
                // Unpaid: no debit, points, invoice or voucher. A late confirmation starts the cancellation.
                app(DeferredPaymentExpiry::class)->confirmed($booking);
                DB::afterCommit(function () use ($bookingId): void {
                    try {
                        app(DeferredPaymentExpiry::class)->afterConfirmation($bookingId);
                    } catch (Throwable $error) {
                        \Illuminate\Support\Facades\Log::warning('Pay later follow-up deferred to the scheduler.', [
                            'booking_id' => $bookingId, 'error_type' => get_class($error),
                        ]);
                    }
                });

                return;
            }

            DB::afterCommit(function () use ($bookingId): void {
                try {
                    $invoice = app(\App\Services\Bookings\B2BConfirmationInvoice::class);

                    DB::transaction(function () use ($invoice, $bookingId): void {
                        $booking = Booking::query()
                            ->whereKey($bookingId)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if (!DB::table('rt_b2b_invoice_mail_deliveries')
                            ->where('booking_id', $bookingId)->exists()) {
                            $invoice->record($booking);
                        }
                    });

                    $invoice->deliver($bookingId);
                } catch (Throwable $error) {
                    \Illuminate\Support\Facades\Log::error(
                        'Confirmed booking invoice requires review.',
                        [
                            'booking_id' => $bookingId,
                            'error_type' => get_class($error),
                        ]
                    );
                }
            });
            DB::afterCommit(function () use ($bookingId): void {
                app(\App\Services\Bookings\RoyalInternalBookingMail::class)->send($bookingId);
            });
        });
        return ['status' => 'ok', 'booking_id' => $bookingId];
    }

    private function recordOutcome(SupplierBookingAttempt $attempt, string $state, ?string $code = null): array
    {
        // A failed local transaction must leave the definitive supplier outcome intact.
        $stored = DB::transaction(function () use ($attempt, $state, $code): string {
            $locked = SupplierBookingAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->state, ['finish_unknown', 'processing'], true)) {
                $locked->state = $state;
                $locked->last_error_code = $code;
                $locked->save();
            }
            return $locked->state;
        });
        return in_array($stored, ['confirmation_received', 'confirmed'], true)
            ? $this->settleConfirmation($attempt)
            : $this->settleFailure($attempt);
    }

    private function settleFailure(SupplierBookingAttempt $attempt): array
    {
        return DB::transaction(function () use ($attempt): array {
            $id = $attempt->booking_id;
            $booking = Booking::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $locked = SupplierBookingAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->state, ['confirmed', 'failed'], true)) {
                return ['status' => $locked->state === 'confirmed' ? 'ok' : 'failed', 'booking_id' => $id];
            }
            if ($locked->state !== 'failure_received' || !in_array($booking->status, ['draft', 'pending_supplier'], true)) {
                throw new RuntimeException('Unexpected booking state during supplier failure.');
            }
            $booking->status = 'failed';
            $booking->save();
            $payments = app(DeferredPayments::class);
            $deferred = $payments->locked($id);
            if ($deferred === null) {
                $this->wallet->release($id);
            } elseif ($deferred->state === 'expired' && $deferred->release_state === 'awaiting_confirmation') {
                $payments->progress($id, ['release_state' => 'completed']);
            } elseif (!$payments->close($id, 'void', 'booking_failed', 'completed')) {
                throw new RuntimeException('Unexpected deferred payment state during supplier failure.');
            }
            $locked->state = 'failed';
            $locked->finished_at = now();
            $locked->save();
            \App\Services\Notifications\BusinessNotificationService::booking($booking, 'failed');
            return ['status' => 'failed', 'booking_id' => $id];
        }, 3);
    }

    /**
     * No-op for Pay now. Pay later needs the stored prebook terms unchanged and still free for an hour and, once
     * the form exists, the exact deposit that Finish will submit. The supplier form carries no cancellation
     * terms, so the terms come from the prebook response bound to the submitted book_hash; if a form ever
     * does carry them, they must match too.
     */
    private function assertDeferredCommittable(string $bookingId, ?array $form = null): void
    {
        if (!DeferredPayments::exists($bookingId)) {
            return;
        }
        $stored = DB::table('rt_booking_cancellation_policies')->where('booking_id', $bookingId)->first();
        $terms = fn (mixed $policy, ?string $currency) => array_replace(
            RoyalCancellationPolicy::fromSupplier($policy), ['rate_currency' => $currency]);
        $payments = app(DeferredPayments::class);
        $payments->assertCommittable($bookingId, 'ratehawk',
            $terms(json_decode($stored->supplier_policy ?? 'null', true), $stored->rate_currency ?? null));
        if ($form === null) {
            return;
        }
        $deposit = RateHawkBookingService::selectDeposit($form['payment_types'] ?? null);
        $price = DB::table('rt_booking_price_snapshots')->where('booking_id', $bookingId)->orderByDesc('version')->first();
        if ($deposit === null || $price?->supplier_cost === null || $deposit['currency_code'] !== trim($price->currency)
            || bccomp((string) $price->supplier_cost, $deposit['amount'], 6) !== 0) {
            throw \App\Exceptions\DeferredPaymentException::termsChanged();
        }
        foreach ($form['payment_types'] as $option) {
            if (($option['type'] ?? null) === 'deposit' && isset($option['cancellation_penalties'])) {
                $payments->assertCommittable($bookingId, 'ratehawk', $terms($option['cancellation_penalties'], $option['currency_code'] ?? null));
            }
        }
    }

    /**
     * Local preflight only. Supplier may still reject valid input; after claim,
     * every exception is conservatively treated as an unknown outcome.
     */
    private function validateFinishInput(
        string $bookingId,
        array $form,
        array $rooms,
        string $email,
        string $phone,
        ?string $comment,
        ?string $resaleAmount = null,
    ): void {
        $attempt = $this->attempt($bookingId);
        if ($attempt === null || $attempt->state !== 'form_ready') {
            throw new RuntimeException('Booking form is not ready.');
        }
        if (($form['partner_order_id'] ?? null) !== $attempt->request_key) {
            throw new RuntimeException('Booking form partner ID mismatch.');
        }
        $orderId = $form['order_id'] ?? null;
        if (!is_int($orderId) || $orderId <= 0 ||
            !SupplierExternalReference::query()->where('attempt_id', $attempt->id)
                ->where('reference_kind', 'ratehawk_order_id')
                ->where('reference_value', (string) $orderId)->exists()) {
            throw new RuntimeException('Booking form order ID mismatch.');
        }
        // Validate the EXACT option RateHawkBookingService will submit (first
        // supported deposit), never merely "some" matching option.
        $deposit = RateHawkBookingService::selectDeposit($form['payment_types'] ?? null);
        if ($deposit === null) {
            throw new RuntimeException('Valid deposit payment option is required.');
        }
        $price = DB::table('rt_booking_price_snapshots')
            ->where('booking_id', $bookingId)->orderByDesc('version')->first();
        if (!$price || $price->supplier_cost === null
            || !preg_match('/^\d+(?:\.\d{1,6})?$/D', (string) $price->supplier_cost)
            || bccomp((string) $price->supplier_cost, '0', 6) <= 0
            || trim((string) $price->currency) !== $deposit['currency_code']
            || bccomp((string) $price->supplier_cost, $deposit['amount'], 6) !== 0) {
            throw new RuntimeException('Supplier deposit does not match latest verified supplier cost.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($phone) < 5 || strlen($phone) > 35) {
            throw new RuntimeException('Invalid booking contact details.');
        }
        if ($comment !== null && (mb_strlen($comment) < 1 || mb_strlen($comment) > 256)) {
            throw new RuntimeException('Invalid hotel comment.');
        }
        if (!array_is_list($rooms) || $rooms === []) {
            throw new RuntimeException('Rooms must be a nonempty list.');
        }
        $requiresGender = ($form['is_gender_specification_required'] ?? false) === true;
        foreach ($rooms as $room) {
            if (!is_array($room) || !isset($room['guests']) || !is_array($room['guests'])
                || !array_is_list($room['guests']) || $room['guests'] === []) {
                throw new RuntimeException('Each room must contain guests.');
            }
            foreach ($room['guests'] as $guest) {
                if (!is_array($guest)) {
                    throw new RuntimeException('Invalid guest.');
                }
                foreach (['first_name', 'last_name'] as $field) {
                    $name = $guest[$field] ?? null;
                    if (!is_string($name) || mb_strlen($name) < 1 || mb_strlen($name) > 50
                        || preg_match('/^[\p{L}\p{M} \'\-,\.\x{2019}]+$/uD', $name) !== 1) {
                        throw new RuntimeException('Invalid guest name.');
                    }
                }
                if (isset($guest['is_child']) && !is_bool($guest['is_child'])) {
                    throw new RuntimeException('Invalid child flag.');
                }
                if (($guest['is_child'] ?? false) === true
                    && (!is_int($guest['age'] ?? null) || $guest['age'] < 0 || $guest['age'] > 17)) {
                    throw new RuntimeException('Invalid child age.');
                }
                if ($requiresGender && !isset($guest['gender'])) {
                    throw new RuntimeException('Guest gender is required.');
                }
                if (isset($guest['gender']) && !in_array($guest['gender'], ['male', 'female', 'unknown'], true)) {
                    throw new RuntimeException('Invalid guest gender.');
                }
                foreach (array_keys($guest) as $field) {
                    if (!in_array($field, ['first_name', 'last_name', 'is_child', 'age', 'gender'], true)) {
                        throw new RuntimeException('Unexpected guest field.');
                    }
                }
            }
        }
        // Build (without sending) the exact supplier payload so every adapter-level
        // check also runs BEFORE the irreversible finish_unknown marker.
        try {
            $this->rateHawk->buildFinishPayload(
                (string) $attempt->request_key, $form, $rooms, $email, $phone, $comment, $resaleAmount
            );
        } catch (Throwable $e) {
            throw new RuntimeException('Invalid booking finish input: ' . $e->getMessage(), 0, $e);
        }
    }

    private function claim(string $bookingId, string $expected, string $next): SupplierBookingAttempt
    {
        return DB::transaction(function () use ($bookingId, $expected, $next): SupplierBookingAttempt {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $this->assertB2BHotel($booking);
            $attempt = $this->attempt($bookingId);
            if ($attempt === null || $attempt->state !== $expected) {
                throw new RuntimeException('Supplier operation already started or is not ready.');
            }
            if ($next === 'finish_unknown') {
                $attempt->booking_cutoff_at = RateHawkBookingPoll::cutoff();
            }
            $attempt->state = $next;
            $attempt->save();
            return $attempt;
        });
    }

    private function attempt(string $bookingId): ?SupplierBookingAttempt
    {
        return SupplierBookingAttempt::query()
            ->where('booking_id', $bookingId)
            ->where('operation', self::OPERATION)
            ->orderBy('attempt_no')
            ->first();
    }

    private function storeReference(SupplierBookingAttempt $attempt, string $kind, string $value): void
    {
        $reference = new SupplierExternalReference();
        $reference->id = (string) Str::uuid();
        $reference->attempt_id = $attempt->id;
        $reference->supplier_id = $attempt->supplier_id;
        $reference->reference_kind = $kind;
        $reference->reference_value = $value;
        $reference->save();
    }

    private function snapshot(SupplierBookingAttempt $attempt): array
    {
        return [
            'booking_id' => (string) $attempt->booking_id,
            'attempt_id' => (string) $attempt->id,
            'partner_order_id' => (string) $attempt->request_key,
            'state' => (string) $attempt->state,
        ];
    }

    private function recordError(string $attemptId, Throwable|string $error): void
    {
        $code = match (true) {
            is_string($error) => $error,
            $error instanceof RateHawkFinishError => $error->supplierCode,
            in_array($error->getCode(), [408, 429], true),
            $error->getCode() >= 500 && $error->getCode() <= 599 => 'http_' . $error->getCode(),
            default => class_basename($error),
        };
        DB::transaction(function () use ($attemptId, $code): void {
            $attempt = SupplierBookingAttempt::query()->whereKey($attemptId)->lockForUpdate()->first();
            if ($attempt !== null && in_array($attempt->state, ['form_unknown', 'finish_unknown', 'processing'], true)) {
                $attempt->last_error_code = $code;
                $attempt->save();
            }
        });
    }

    private function assertB2BHotel(Booking $booking): void
    {
        abort_if($booking->source === 'offline',409,'Offline bookings cannot use RateHawk.');
        if ($booking->channel !== 'b2b' || $booking->service_type !== 'hotel'
            || !$booking->company_id || $booking->currency !== 'USD') {
            throw new RuntimeException('Only USD B2B company hotel bookings are supported.');
        }
    }
}
