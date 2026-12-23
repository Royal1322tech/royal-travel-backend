<?php

declare(strict_types=1);

namespace App\Services\Hotels;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Admin B2C sandbox-only supplier Finish workflow.
 * No wallet/payment capture. No controller/route is registered intentionally.
 * Call only after explicit operator approval; NEVER retry Finish after uncertainty.
 */
final class AdminRateHawkBookingFinishService
{
    private const OPERATION = 'ratehawk_hotel_booking';
    private const MAX_PREBOOK_AGE_SECONDS = 600;

    public function __construct(private readonly RateHawkBookingService $rateHawk) {}

    /** Read-only preflight. Returns no personal data or supplier hashes. */
    public function preview(string $bookingId): array
    {
        $data = $this->loadAndValidate($bookingId);
        return [
            'booking_id' => $bookingId,
            'attempt_id' => (string) $data['attempt']->id,
            'state' => (string) $data['attempt']->state,
            'currency' => 'USD',
            'supplier_cost' => (string) $data['price']->supplier_cost,
            'room_count' => count($data['rooms']),
            'guest_count' => array_sum(array_map(static fn (array $room): int => count($room['guests']), $data['rooms'])),
            'sandbox' => true,
            'finish_enabled' => config('services.ratehawk.allow_sandbox_finish') === true,
        ];
    }

    /** Sends ONE supplier Finish request; never called from a public route. */
    public function finish(string $bookingId): array
    {
        return RateHawkBookingPoll::exclusive($bookingId, fn () => $this->finishLocked($bookingId), startingFinish: true);
    }

    private function finishLocked(string $bookingId): array
    {
        $this->assertSandbox();
        if (config('services.ratehawk.allow_sandbox_finish') !== true) {
            throw new RuntimeException('Sandbox Finish is disabled. Explicit approval and configuration required.');
        }
        // Checked before the attempt is claimed: a missing setting never leaves an unknown Finish.
        $notificationEmail = RateHawkBookingService::notificationEmail();

        // Revalidate under lock immediately before committing the irreversible-send marker.
        $data = DB::transaction(function () use ($bookingId): array {
            $data = $this->loadAndValidate($bookingId, true);
            $claimed = DB::table('rt_supplier_booking_attempts')->where('id', $data['attempt']->id)
                ->where('state', 'form_ready')->update(['state' => 'finish_unknown', 'booking_cutoff_at' => RateHawkBookingPoll::cutoff()]);
            if ($claimed !== 1) {
                throw new RuntimeException('Finish was already claimed.');
            }
            return $data;
        }, 3);

        try {
            $this->rateHawk->startBooking(
                (string) $data['attempt']->request_key,
                $data['form'],
                $data['rooms'],
                // RateHawk emails (with the supplier net price) go only to Royal's mailbox, never the
                // typed contact email (kept with the booking for Royal's own emails).
                $notificationEmail,
                $data['phone'],
            );
        } catch (Throwable $e) {
            if ($e instanceof RateHawkFinishError && $e->isDefinitive()) {
                return $this->recordOutcome($bookingId, $data['attempt']->id, 'failure_received', $e->supplierCode);
            }
            DB::table('rt_supplier_booking_attempts')->where('id', $data['attempt']->id)
                ->where('state', 'finish_unknown')
                ->update(['last_error_code' => substr(class_basename($e), 0, 120)]);
            throw new RuntimeException('Finish outcome UNKNOWN. Do not retry; use reconcile().', 0, $e);
        }
        return ['booking_id' => $bookingId, 'state' => 'finish_unknown', 'next' => 'reconcile'];
    }

    /** Read-only supplier status request, followed by guarded local state update. */
    public function reconcile(string $bookingId): array
    {
        return RateHawkBookingPoll::exclusive($bookingId, fn () => $this->reconcileLocked($bookingId));
    }

    private function reconcileLocked(string $bookingId): array
    {
        $this->assertSandbox();
        $this->assertB2C(DB::table('rt_bookings')->where('id', $bookingId)->first());
        $attempt = DB::table('rt_supplier_booking_attempts')->where('booking_id', $bookingId)
            ->where('operation', self::OPERATION)->firstOrFail();
        if (in_array($attempt->state, ['confirmed', 'failed'], true)) {
            return ['booking_id' => $bookingId, 'status' => $attempt->state === 'confirmed' ? 'ok' : 'failed'];
        }
        if (in_array($attempt->state, ['confirmation_received', 'failure_received'], true)) {
            return $this->settle($bookingId, $attempt->id);
        }
        if (!in_array($attempt->state, ['processing', 'finish_unknown'], true)) {
            throw new RuntimeException('Booking is not awaiting Finish reconciliation.');
        }
        if (!RateHawkBookingPoll::claim($attempt->id)) {
            return ['booking_id' => $bookingId, 'status' => 'processing'];
        }
        try {
            $status = $this->rateHawk->checkStatus($attempt->request_key);
        } catch (Throwable $e) {
            return ['booking_id' => $bookingId, 'status' => 'unknown'];
        }
        if ($status['status'] === 'ok') {
            return $this->recordOutcome($bookingId, $attempt->id, 'confirmation_received');
        }
        if (RateHawkBookingPoll::definitiveStatusError($status['error'])) {
            return $this->recordOutcome($bookingId, $attempt->id, 'failure_received', $status['error']);
        }
        if (in_array($status['status'], ['processing', '3ds'], true)) {
            DB::table('rt_supplier_booking_attempts')->where('id', $attempt->id)
                ->whereIn('state', ['finish_unknown', 'processing'])->update(['state' => 'processing']);
            return ['booking_id' => $bookingId, 'status' => $status['status']];
        }
        // Error classification is supplier-specific. Do not release funds or retry.
        return ['booking_id' => $bookingId, 'status' => 'supplier_error_review',
            'supplier_error' => is_string($status['error'] ?? null) ? $status['error'] : null];
    }

    private function recordOutcome(string $bookingId, string $attemptId, string $state, ?string $code = null): array
    {
        DB::table('rt_supplier_booking_attempts')->where('id', $attemptId)
            ->whereIn('state', ['processing', 'finish_unknown'])
            ->update(['state' => $state, 'last_error_code' => $code]);
        return $this->settle($bookingId, $attemptId);
    }

    private function settle(string $bookingId, string $attemptId): array
    {
        return DB::transaction(function () use ($bookingId, $attemptId): array {
            $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->first();
            $this->assertB2C($booking);
            $attempt = DB::table('rt_supplier_booking_attempts')->where('id', $attemptId)->lockForUpdate()->firstOrFail();
            if (!in_array($attempt->state, ['confirmation_received', 'failure_received'], true)
                || !in_array($booking->status, ['draft', 'pending_supplier'], true)) {
                throw new RuntimeException('Unexpected booking state during reconciliation.');
            }
            $confirmed = $attempt->state === 'confirmation_received';
            $state = $confirmed ? 'confirmed' : 'failed';
            DB::table('rt_bookings')->where('id', $bookingId)
                ->update($confirmed ? ['status' => $state, 'confirmed_at' => now()] : ['status' => $state]);
            DB::table('rt_supplier_booking_attempts')->where('id', $attemptId)
                ->update(['state' => $state, 'finished_at' => now()]);
            return ['booking_id' => $bookingId, 'status' => $confirmed ? 'ok' : 'failed'];
        }, 3);
    }

    private function loadAndValidate(string $bookingId, bool $lock = false): array
    {
        $this->assertSandbox();
        $bookingQuery = DB::table('rt_bookings')->where('id', $bookingId);
        $booking = ($lock ? $bookingQuery->lockForUpdate() : $bookingQuery)->first();
        $this->assertB2C($booking);
        if ($booking->status !== 'draft') {
            throw new RuntimeException('Expected draft booking.');
        }
        $attemptQuery = DB::table('rt_supplier_booking_attempts')
            ->where('booking_id', $bookingId)->where('operation', self::OPERATION);
        $attempt = ($lock ? $attemptQuery->lockForUpdate() : $attemptQuery)->first();
        if (!$attempt || $attempt->state !== 'form_ready'
            || (string) $attempt->supplier_id !== (string) $booking->supplier_id) {
            throw new RuntimeException('Booking form is not ready or Finish was already claimed.');
        }
        $supplier = DB::table('rt_suppliers')->where('id', $booking->supplier_id)
            ->where('code', 'RATEHAWK')->where('adapter_code', 'RATEHAWK')
            ->where('status', 'active')->exists();
        if (!$supplier) { throw new RuntimeException('RateHawk supplier is not active.'); }
        $offer = DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $bookingId)->first();
        $hotel = DB::table('rt_hotel_booking_details')->where('booking_id', $bookingId)->first();
        $price = DB::table('rt_booking_price_snapshots')
            ->where('booking_id', $bookingId)->orderByDesc('version')->first();
        $stored = DB::table('rt_ratehawk_booking_forms')->where('attempt_id', $attempt->id)->first();
        if (!$offer || !$hotel || !$price || !$stored || $offer->environment !== 'sandbox'
            || $offer->currency !== 'USD' || $price->currency !== 'USD'
            || filter_var($offer->price_changed, FILTER_VALIDATE_BOOLEAN)
            || !hash_equals((string) $offer->prebook_hash, (string) $hotel->supplier_offer_ref)
            || !preg_match('/^p-\S+$/D', (string) $offer->prebook_hash)) {
            throw new RuntimeException('Inconsistent RateHawk offer, booking form, or price.');
        }
        $age = now('UTC')->getTimestamp() - CarbonImmutable::parse($offer->prebook_verified_at, 'UTC')->getTimestamp();
        if ($age < 0 || $age >= self::MAX_PREBOOK_AGE_SECONDS) {
            throw new RuntimeException('Prebook is stale. Do not Finish; investigate existing form before new draft.');
        }
        foreach ([(string) $offer->supplier_cost, (string) $price->supplier_cost] as $amount) {
            if (!preg_match('/^\d+(?:\.\d{1,6})?$/D', $amount) || bccomp($amount, '0', 6) <= 0) {
                throw new RuntimeException('Invalid supplier cost.');
            }
        }
        if (bccomp((string) $offer->supplier_cost, (string) $price->supplier_cost, 6) !== 0) {
            throw new RuntimeException('Supplier price changed since Prebook.');
        }
        $form = json_decode(Crypt::decryptString($stored->response_encrypted), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($form) || ($form['partner_order_id'] ?? null) !== (string) $attempt->request_key
            || !isset($form['order_id']) || !is_scalar($form['order_id'])
            || !DB::table('rt_supplier_external_refs')->where('attempt_id', $attempt->id)
                ->where('reference_kind', 'ratehawk_order_id')
                ->where('reference_value', (string) $form['order_id'])->exists()) {
            throw new RuntimeException('Stored booking form does not match supplier references.');
        }
        // Validate the EXACT deposit option RateHawkBookingService will submit.
        $deposit = RateHawkBookingService::selectDeposit($form['payment_types'] ?? null);
        if ($deposit === null || $deposit['currency_code'] !== 'USD'
            || bccomp($deposit['amount'], (string) $price->supplier_cost, 6) !== 0) {
            throw new RuntimeException('Booking form deposit differs from verified supplier cost.');
        }
        $contact = DB::table('rt_booking_supplier_contacts')->where('booking_id', $bookingId)->first();
        if (!$contact) { throw new RuntimeException('Missing encrypted contact.'); }
        $email = Crypt::decryptString($contact->email_encrypted);
        $phone = Crypt::decryptString($contact->phone_encrypted);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($phone) < 5 || strlen($phone) > 35) {
            throw new RuntimeException('Invalid contact details.');
        }
        $guests = DB::table('rt_booking_guests')->where('booking_id', $bookingId)
            ->orderBy('room_index')->orderByDesc('is_lead')->orderBy('guest_type')->orderBy('id')->get();
        $rooms = [];
        foreach ($guests as $guest) {
            $index = (int) $guest->room_index;
            if ($index < 0 || $index >= (int) $hotel->rooms_count) {
                throw new RuntimeException('Guest room index mismatch.');
            }
            $g = ['first_name' => (string) $guest->first_name, 'last_name' => (string) $guest->last_name,
                'is_child' => $guest->guest_type === 'child'];
            if ($g['is_child']) { $g['age'] = (int) $guest->age; }
            if ($guest->gender !== null) { $g['gender'] = (string) $guest->gender; }
            $rooms[$index]['guests'][] = $g;
        }
        if (count($rooms) !== (int) $hotel->rooms_count || array_keys($rooms) !== range(0, count($rooms) - 1)) {
            throw new RuntimeException('Room occupancy mismatch.');
        }
        if (($form['is_gender_specification_required'] ?? false) === true) {
            foreach ($rooms as $room) {
                foreach ($room['guests'] as $guest) {
                    if (!isset($guest['gender'])) { throw new RuntimeException('Supplier requires guest gender.'); }
                }
            }
        }
        // Build (without sending) the exact supplier payload now, so invalid local
        // input fails BEFORE the irreversible finish_unknown marker is committed.
        try {
            $this->rateHawk->buildFinishPayload((string) $attempt->request_key, $form, $rooms, $email, $phone);
        } catch (Throwable $e) {
            throw new RuntimeException('Invalid booking finish input: ' . $e->getMessage(), 0, $e);
        }
        return compact('attempt', 'form', 'rooms', 'email', 'phone', 'price');
    }

    private function assertSandbox(): void
    {
        if (config('services.ratehawk.environment') !== 'sandbox'
            || config('services.ratehawk.sandbox_url') !== 'https://api-sandbox.ratehawk.com') {
            throw new RuntimeException('Sandbox-only booking confirmation service.');
        }
    }

    private function assertB2C(?object $booking): void
    {
        if (!$booking || $booking->channel !== 'b2c' || $booking->service_type !== 'hotel'
            || $booking->company_id !== null || $booking->currency !== 'USD') {
            throw new RuntimeException('Only USD B2C hotel bookings are supported.');
        }
    }
}
