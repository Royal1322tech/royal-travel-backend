<?php

namespace App\Services\Bookings;

use App\Services\Bookings\Deferred\DeferredPaymentExpiry;
use App\Services\Bookings\Deferred\DeferredPaymentOutbox;
use App\Services\Bookings\Deferred\DeferredPayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class BookingCancellationService
{
    /** An unpaid cancellation is sent only with this much verified free time left at the supplier. */
    private const DISPATCH_SAFETY_SECONDS = 300;

    public function __construct(
        private RateHawkCancellation $supplier,
        private B2BBookingRefundService $wallet,
        private CancellationActivity $activity,
    ) {}

    private function policy(string $id): ?object
    {
        return DB::table('rt_booking_cancellation_policies')->where('booking_id', $id)->first();
    }

    private function supplierCost(object $booking): ?int
    {
        $price = DB::table('rt_booking_price_snapshots')->where('booking_id', $booking->id)->latest('version')->first(['supplier_cost', 'currency']);

        return RoyalCancellationPolicy::money([
            'amount' => (string) ($price?->supplier_cost ?? ''),
            'currency_code' => trim($price?->currency ?? ''),
        ], trim($booking->currency));
    }

    public function preview(object $booking): array
    {
        if (($booking->source ?? null)==='offline') return app(\App\Services\Offline\OfflineBooking::class)->preview($booking->id);
        $quote = $this->quote($booking, $this->policy($booking->id));
        $state = $this->latest($booking->id)['status'] ?? null;
        if ($state !== null && $state !== 'awaiting_acceptance') {
            $quote['can_request_cancellation'] = false;
        }

        return $quote;
    }

    public function refreshPreview(string $id): array
    {
        $booking = DB::table('rt_bookings')->where('id', $id)->firstOrFail();
        if (($booking->source ?? null)==='offline') return $this->preview($booking);
        if ($booking->status !== 'confirmed') {
            return $this->preview($booking);
        }
        $policy = $this->freshPolicy($this->supplier->partner($id));

        return DB::transaction(function () use ($id, $policy): array {
            $locked = DB::table('rt_bookings')->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'confirmed') {
                return $this->preview($locked);
            }
            DB::table('rt_booking_cancellation_policies')->updateOrInsert(['booking_id' => $id], $policy + ['created_at' => now()]);

            return $this->preview($locked);
        });
    }

    /**
     * Read-only evaluation for customer documents (voucher). Uses the stored policy and the
     * same supplier-cost path as preview(); no supplier call and no state change. Callers must
     * allowlist the result: it includes the internal penalty.
     */
    public function documentPolicy(object $booking): array
    {
        if (($booking->source ?? null)==='offline') return app(\App\Services\Offline\OfflineBooking::class)->policy($booking->id);
        return RoyalCancellationPolicy::evaluate($this->policy($booking->id), $this->supplierCost($booking), trim($booking->currency));
    }

    private function quote(object $booking, array|object|null $record): array
    {
        $currency = trim($booking->currency);
        $policy = RoyalCancellationPolicy::evaluate($record, $this->supplierCost($booking), $currency);
        $penalty = $policy['penalty'];
        unset($policy['penalty']);
        $free = $policy['type'] === 'free_cancellation';
        // An unpaid pay later booking has nothing to refund; null keeps meaning "capture not verified".
        $paid = DeferredPayments::unpaid($booking->id) ? 0 : $this->wallet->paid($booking);
        $quote = $policy + [
            'booking_status' => $booking->status,
            'currency' => $currency,
            'paid_cents' => $paid,
            'estimated_cancellation_charge_cents' => $free ? 0 : null,
            'estimated_refund_cents' => $free ? $paid : null,
            'requires_admin_approval' => $policy['verified'] && !$free,
            'can_request_cancellation' => $booking->status === 'confirmed' && $booking->service_type === 'hotel'
                && $policy['verified'] && $paid !== null,
        ];

        return $quote + ['preview_token' => hash_hmac('sha256', json_encode([$booking->id, $quote, $penalty], JSON_THROW_ON_ERROR), (string) config('app.key'))];
    }

    public function latest(string $bookingId): ?array
    {
        if (DB::table('rt_bookings')->where('id',$bookingId)->where('source','offline')->exists()) {
            $s=app(\App\Services\Offline\OfflineBooking::class)->status($bookingId);
            if ($s['cancellation_status']===null) return null;
            return array_replace($s,['status'=>$s['cancellation_status']])+['refund_status'=>$s['refund_status'],'currency'=>'USD','approved_refund_cents'=>$s['approved_refund_minor'],
                'settled_refund_cents'=>$s['settled_refund_minor'],'paid_cents'=>null,'next_action'=>'offline_admin_review',
                'estimated_cancellation_charge_cents'=>null,'estimated_refund_cents'=>null];
        }
        $request = DB::table('rt_cancellation_requests')->where('booking_id', $bookingId)->latest('created_at')->latest('id')->first();

        return $request ? $this->publicRequest($request) : null;
    }

    public function publicRequest(object $request): array
    {
        $snapshot = json_decode($request->royal_policy_snapshot ?? 'null', true);

        return [
            'id' => $request->id,
            'status' => $request->status,
            'origin' => $request->source === 'payment_deadline' ? 'payment_deadline' : 'request',
            'under_verification' => in_array($request->status, ['pending_supplier', 'manual_review'], true),
            'type' => $snapshot['type'] ?? null,
            'currency' => trim($request->currency ?? ''),
            'created_at' => $request->created_at,
            'completed_at' => $request->completed_at,
            'free_cancellation_until' => $snapshot['free_cancellation_until'] ?? null,
            'refund_status' => $request->refund_status,
            'refund_cents' => $request->workflow_version === null ? $request->refund_cents : $request->approved_refund_cents,
            'estimated_charge_cents' => $snapshot['estimated_cancellation_charge_cents'] ?? null,
            'estimated_refund_cents' => $snapshot['estimated_refund_cents'] ?? null,
            'approved_refund_cents' => $request->approved_refund_cents,
            'settled_refund_cents' => $request->settled_refund_cents
                ?? ($request->workflow_version === null && $request->refund_status === 'completed' ? $request->refund_cents : null),
            'refund_destination' => 'agency_wallet',
            'next_action' => match (true) {
                $request->status === 'pending_admin' => 'royal_cancellation_review',
                $request->status === 'awaiting_acceptance' => 'accept_updated_terms',
                $request->status === 'manual_review' => 'royal_cancellation_review',
                $request->refund_status === 'pending_review' => 'royal_refund_review',
                $request->refund_status === 'failed' => 'royal_refund_recovery',
                default => null,
            },
        ];
    }

    private function freshPolicy(string $key): array
    {
        try {
            return RoyalCancellationPolicy::fromSupplier($this->supplier->info($key)['cancellation_info'] ?? null);
        } catch (Throwable) {
            abort(503, 'Cancellation terms could not be verified. Please try again.');
        }
    }

    public function submit(string $id, int $actor, string $source, array $data): array
    {
        if (DB::table('rt_bookings')->where('id',$id)->where('source','offline')->exists()) {
            return app(\App\Services\Offline\OfflineBooking::class)->cancel($id,$actor,$data['reason'],
                (bool)($data['accept_cancellation_terms']??false),$data['preview_token']??null);
        }
        $latest = $this->latest($id);
        if ($latest && $latest['status'] !== 'awaiting_acceptance') {
            return $latest;
        }

        $due = DB::table('rt_booking_deferred_payments')->where('booking_id', $id)->where('state', 'unpaid')
            ->whereRaw('deadline_at <= clock_timestamp()')->exists();
        if ($due && app(DeferredPaymentExpiry::class)->expire($id)) {
            return $this->latest($id) ?? abort(409, 'The payment deadline passed. Cancellation is under verification.');
        }

        $key = $this->supplier->partner($id);
        $policy = $this->freshPolicy($key);
        $result = DB::transaction(function () use ($id, $actor, $source, $data, $policy): array {
            $booking = DB::table('rt_bookings')->where('id', $id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('rt_cancellation_requests')->where('booking_id', $id)->latest('created_at')->latest('id')->first();
            if ($existing && $existing->status !== 'awaiting_acceptance') {
                return ['id' => $existing->id, 'send' => false];
            }
            abort_unless($booking->status === 'confirmed' && $booking->service_type === 'hotel', 409);
            $quote = $this->quote($booking, $policy);
            DB::table('rt_booking_cancellation_policies')->updateOrInsert(['booking_id' => $id], $policy + ['created_at' => now()]);
            if (!$quote['verified'] || !hash_equals($quote['preview_token'], $data['preview_token'] ?? '')) {
                return ['changed' => true];
            }
            abort_unless(!empty($data['accept_cancellation_terms']), 409, 'Accept the cancellation terms.');
            abort_if($quote['type'] === 'non_refundable' && empty($data['accept_non_refundable']), 409, 'Accept the non-refundable terms.');
            abort_if(in_array($source, ['website', 'portal'], true) && !$quote['can_request_cancellation'], 409, 'Payment requires manual review.');

            $requestId = $existing?->id ?? (string) Str::uuid();
            $unpaid = DeferredPayments::unpaid($id);
            $send = !$quote['requires_admin_approval'];
            $values = [
                'requested_by' => $actor, 'source' => $source, 'reason' => $data['reason'],
                'status' => $send ? 'pending_supplier' : 'pending_admin',
                'currency' => $quote['currency'],
                'workflow_version' => $existing ? $existing->workflow_version
                    : ($booking->selling_price_wallet ? B2BBookingRefundService::SELLING_PRICE_WORKFLOW : 2),
                'royal_policy_snapshot' => json_encode($quote, JSON_THROW_ON_ERROR),
                'accepted_supplier_policy' => $policy['supplier_policy'],
                'accepted_at' => now(), 'paid_cents' => $quote['paid_cents'],
                'refund_status' => $unpaid ? 'not_applicable' : 'pending', 'sent_at' => $send ? now() : null,
            ];
            if ($existing) {
                // Older pending action emails no longer apply once that revision is accepted.
                DB::table('rt_cancellation_events')->where('request_id', $requestId)->where('event', 'terms_changed')
                    ->where('mail_state', 'pending')->update(['mail_state' => 'suppressed', 'updated_at' => now()]);
                DB::table('rt_cancellation_requests')->where('id', $requestId)->update($values);
            } else {
                DB::table('rt_cancellation_requests')->insert($values + ['id' => $requestId, 'booking_id' => $id, 'created_at' => now()]);
            }
            if ($unpaid) {
                // Pay is closed from the moment a cancellation starts, whatever its outcome.
                app(DeferredPayments::class)->close($id, 'void', $source === 'admin' ? 'royal_cancellation' : 'customer_cancellation', 'requested', $requestId);
            }
            $this->activity->record($requestId, 'request_submitted', $actor, $data['reason'], [
                'accepted_terms' => $quote, 'supplier_policy' => json_decode($policy['supplier_policy'], true),
            ]);
            $this->activity->record($requestId, $send ? 'pending_supplier' : 'pending_admin');
            if (!$send) {
                $this->activity->adminAction($requestId, 'cancellation_approval');
            }

            return ['id' => $requestId, 'send' => $send];
        });
        abort_if(!empty($result['changed']), 409, 'Cancellation terms changed. Refresh the preview and accept the current terms.');
        if ($result['send']) {
            $this->dispatch($result['id'], $key);
        }

        return $this->latest($id);
    }

    public function decideCancellation(string $bookingId, string $id, int $actor, bool $approve, ?string $reason): void
    {
        abort_if(!$approve && trim((string) $reason) === '', 422, 'A cancellation rejection reason is required.');
        $key = $approve ? $this->supplier->partner($bookingId) : null;
        $policy = $approve ? $this->freshPolicy($key) : null;
        $send = DB::transaction(function () use ($bookingId, $id, $actor, $approve, $reason, $policy): bool {
            $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            $request = $this->locked($id, $bookingId);
            abort_unless($request->workflow_version !== null && $booking->status === 'confirmed'
                && $request->sent_at === null && in_array($request->status, $approve ? ['pending_admin'] : ['pending_admin', 'awaiting_acceptance'], true), 409);
            if (!$approve) {
                abort_if(DeferredPayments::unpaid($bookingId), 409,
                    'An unpaid pay later booking cannot return to active. Approve the cancellation or resolve it with the supplier.');
                $this->update($id, ['status' => 'rejected', 'refund_status' => null, 'completed_at' => now()]);
                $this->activity->record($id, 'cancellation_rejected', $actor, $reason);
                $this->activity->outcome($id, 'rejected');

                return false;
            }

            $current = $this->quote($booking, $policy);
            $previous = json_decode($request->royal_policy_snapshot, true);
            DB::table('rt_booking_cancellation_policies')->updateOrInsert(['booking_id' => $bookingId], $policy + ['created_at' => now()]);
            if (!$current['verified'] || !hash_equals($previous['preview_token'], $current['preview_token'])) {
                $this->update($id, ['status' => 'awaiting_acceptance']);
                $this->activity->record($id, 'terms_changed', $actor);

                return false;
            }

            $this->update($id, ['status' => 'pending_supplier', 'sent_at' => now()]);
            $this->activity->record($id, 'cancellation_approved', $actor, $reason);
            $this->activity->record($id, 'pending_supplier');

            return true;
        });
        if ($send) {
            $this->dispatch($id, $key);
        }
    }

    private function dispatch(string $id, string $key): void
    {
        try {
            $response = $this->supplier->cancel($key);
            $data = is_array($response['data'] ?? null) ? $response['data'] : [];
            if (($response['status'] ?? null) === 'ok' && ($data['status'] ?? 'cancelled') === 'cancelled'
                && isset($data['amount_payable'], $data['amount_refunded'])) {
                $this->confirm($id, $data);
                $this->settleApproved($id);
            } elseif (($response['status'] ?? null) === 'error'
                && in_array($response['error'] ?? null, ['order_not_cancellable', 'sandbox_restriction'], true)) {
                DB::transaction(function () use ($id, $response): void {
                    if ($this->locked($id)->status === 'pending_supplier') {
                        $this->update($id, ['supplier_result' => json_encode(['error' => $response['error']], JSON_THROW_ON_ERROR)]);
                        $this->activity->record($id, 'supplier_response_pending', details: ['error' => $response['error']]);
                    }
                });
                $this->reconcile(DB::table('rt_cancellation_requests')->where('id', $id)->firstOrFail());
            } else {
                DB::transaction(function () use ($id, $response): void {
                    $request = $this->locked($id);
                    if ($request->status === 'pending_supplier') {
                        $status = in_array($response['status'] ?? null, ['ok', 'error', 'processing'], true)
                            ? $response['status'] : 'unknown';
                        $reason = in_array($response['error'] ?? null, ['lock', 'unknown', 'order_not_found'], true)
                            ? $response['error'] : null;
                        $this->activity->record($id, 'supplier_response_pending', details: ['status' => $status, 'error' => $reason]);
                    }
                });
            }
        } catch (Throwable $error) {
            Log::warning('Cancellation requires supplier reconciliation.', ['request_id' => $id, 'error_type' => get_class($error)]);
        }
    }

    public function confirm(string $id, array $data, ?int $actor = null): void
    {
        DB::transaction(function () use ($id, $data, $actor): void {
            $bookingId = DB::table('rt_cancellation_requests')->where('id', $id)->value('booking_id');
            $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            $request = $this->locked($id, $bookingId);
            if ($request->supplier_confirmed_at || !in_array($request->status, ['pending_supplier', 'manual_review'], true)) {
                return;
            }
            abort_unless(in_array($booking->status, ['confirmed', 'cancelled'], true), 409);
            $currency = trim($booking->currency);
            $charge = RoyalCancellationPolicy::money($data['amount_payable'] ?? null, $currency);
            $refund = RoyalCancellationPolicy::money($data['amount_refunded'] ?? null, $currency);
            DB::table('rt_bookings')->where('id', $bookingId)->update([
                'status' => 'cancelled', 'updated_at' => now(), 'version' => $booking->version + 1,
            ]);
            app(\App\Services\Loyalty\B2BLoyaltyService::class)->settle($bookingId);
            $type = json_decode($request->royal_policy_snapshot ?? 'null', true)['type'] ?? null;
            $refundStatus = $this->refundStatusFor($type, $refund);
            $unpaid = DeferredPayments::unpaid($bookingId);
            $paid = $unpaid ? null : $this->wallet->automaticCapture($booking, $request, $charge, $refund);
            $automatic = $paid !== null;
            $this->update($id, [
                'status' => 'cancelled', 'supplier_confirmed_at' => now(), 'completed_at' => now(),
                'supplier_charge_cents' => $charge, 'supplier_refund_cents' => $refund,
                'supplier_currency' => $charge !== null || $refund !== null ? $currency : null,
                'supplier_result' => json_encode(array_intersect_key($data, array_flip(['amount_payable', 'amount_refunded', 'amount_sell', 'status'])), JSON_THROW_ON_ERROR),
                'refund_status' => $unpaid ? 'not_applicable' : ($automatic ? 'full_approved' : $refundStatus),
            ] + ($automatic ? ['approved_refund_cents' => $paid, 'refund_approved_at' => now(), 'refund_approved_by' => null] : []));
            $this->activity->record($id, 'cancelled', $actor, details: [
                'supplier_response' => array_intersect_key($data, array_flip(['amount_payable', 'amount_refunded', 'amount_sell', 'status'])),
            ]);
            \App\Services\Notifications\BusinessNotificationService::booking($booking, 'cancelled');
            if ($unpaid) {
                // Nothing was captured: no refund, no finance review. Any supplier charge is Royal's own exposure.
                app(DeferredPayments::class)->progress($bookingId, ['release_state' => 'completed', 'next_attempt_at' => null]);
                $this->activity->outcome($id, $request->source === 'payment_deadline' ? 'cancelled_payment_deadline' : 'cancelled_unpaid');
                if ($charge !== 0) {
                    app(DeferredPaymentOutbox::class)->alert($bookingId, 'supplier_charge');
                }
            } elseif ($automatic) {
                $this->activity->record($id, 'full_refund_auto_approved', details: ['approved_cents' => $paid, 'rule' => 'free_cancellation']);
            } elseif ($refundStatus === 'not_required') {
                $this->activity->record($id, 'non_refundable');
                $this->activity->outcome($id, 'cancelled_no_refund');
            } else {
                $this->activity->adminAction($id, 'refund_review');
            }
        });
    }

    /**
     * Refund state after a verified supplier cancellation. A verified zero refund needs no wallet
     * credit only when the accepted terms were non-refundable; a zero or missing refund on a free
     * cancellation, or any other unexpected result, goes to Finance review.
     */
    private function refundStatusFor(?string $type, ?int $refund): string
    {
        return $refund === 0 && $type === 'non_refundable' ? 'not_required' : 'pending_review';
    }

    public function verifyRefund(string $bookingId, string $id, int $actor): void
    {
        $request = DB::table('rt_cancellation_requests')->where('id', $id)->where('booking_id', $bookingId)->firstOrFail();
        abort_unless($request->supplier_confirmed_at && in_array($request->refund_status, ['pending', 'manual_review', 'pending_review'], true), 409);
        $order = $this->supplier->info($this->supplier->partner($bookingId));
        abort_unless(($order['status'] ?? null) === 'cancelled', 409, 'Cancellation has not been verified.');

        DB::transaction(function () use ($bookingId, $id, $actor, $order): void {
            $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            $locked = $this->locked($id, $bookingId);
            abort_unless($booking->status === 'cancelled' && $locked->supplier_confirmed_at
                && in_array($locked->refund_status, ['pending', 'manual_review', 'pending_review'], true), 409);
            $currency = trim($booking->currency);
            $charge = RoyalCancellationPolicy::money($order['amount_payable'] ?? null, $currency)
                ?? ($locked->supplier_currency === $currency ? $locked->supplier_charge_cents : null);
            $refund = RoyalCancellationPolicy::money($order['amount_refunded'] ?? null, $currency)
                ?? ($locked->supplier_currency === $currency ? $locked->supplier_refund_cents : null);
            $this->update($id, [
                'supplier_charge_cents' => $charge, 'supplier_refund_cents' => $refund,
                'supplier_currency' => $charge !== null || $refund !== null ? $currency : null,
                'refund_status' => $refundStatus = $this->refundStatusFor(json_decode($locked->royal_policy_snapshot ?? 'null', true)['type'] ?? null, $refund),
                'supplier_result' => json_encode(array_intersect_key($order, array_flip(['amount_payable', 'amount_refunded', 'amount_sell', 'status'])), JSON_THROW_ON_ERROR),
            ]);
            $this->activity->record($id, 'supplier_amounts_verified', $actor, details: ['charge_cents' => $charge, 'refund_cents' => $refund, 'currency' => $currency]);
            if ($refundStatus === 'not_required') {
                $this->activity->record($id, 'non_refundable');
                $this->activity->outcome($id, 'cancelled_no_refund');
            }
        });
    }

    public function decideRefund(string $bookingId, string $id, int $actor, string $action, ?int $amount, ?string $reason): void
    {
        abort_unless(in_array($action, ['approve_full', 'approve_partial', 'adjust', 'reject', 'note', 'retry'], true), 422);
        abort_if(in_array($action, ['adjust', 'reject', 'note', 'retry'], true) && trim((string) $reason) === '',
            422, 'A refund reason or note is required.');

        DB::transaction(function () use ($bookingId, $id, $actor, $action, $amount, $reason): void {
            $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            $request = $this->locked($id, $bookingId);
            abort_unless($booking->status === 'cancelled' && $request->supplier_confirmed_at, 409);
            if ($action === 'note') {
                $this->activity->record($id, 'refund_note', $actor, $reason);

                return;
            }
            if ($action === 'retry') {
                abort_unless($request->refund_status === 'failed' && $request->refund_approved_at, 409);
                $this->update($id, ['refund_status' => 'processing']);
                $this->activity->record($id, 'refund_retry', $actor, $reason);

                return;
            }
            abort_unless($request->refund_status === 'pending_review', 409);
            if ($action === 'reject') {
                $this->update($id, ['refund_status' => 'rejected']);
                $this->activity->record($id, 'refund_rejected', $actor, $reason);
                $this->activity->outcome($id, 'cancelled_refund_declined');

                return;
            }

            $paid = $this->wallet->paid($booking);
            abort_unless($paid !== null && $paid === (int) $request->paid_cents
                && $request->supplier_refund_cents > 0 && $request->supplier_currency === trim($booking->currency), 409, 'Verified supplier refund and wallet capture are required.');
            $amount = $action === 'approve_full' ? $paid : $amount;
            abort_unless($amount !== null && $amount > 0 && $amount <= $paid
                && ($action !== 'approve_partial' || $amount < $paid), 422, 'Invalid agency wallet refund.');
            $this->update($id, [
                'workflow_version' => $request->workflow_version ?? 2, 'approved_refund_cents' => $amount, 'refund_approved_by' => $actor,
                'refund_approved_at' => now(), 'refund_status' => $amount === $paid ? 'full_approved' : 'partial_approved',
            ]);
            $this->activity->record($id, $amount === $paid ? 'full_refund_approved' : 'partial_refund_approved', $actor, $reason, ['action' => $action]);
        });
    }

    public function settle(string $id): void
    {
        abort_unless(config('services.ratehawk.environment') === 'sandbox' && config('services.ratehawk.allow_sandbox_finish'), 409);
        $states = ['full_approved', 'partial_approved', 'processing'];
        DB::transaction(function () use ($id, $states): void {
            $request = $this->locked($id);
            if ($request->workflow_version !== null && $request->supplier_confirmed_at && in_array($request->refund_status, $states, true)) {
                if ($request->refund_status !== 'processing') {
                    $this->update($id, ['refund_status' => 'processing']);
                    $this->activity->record($id, 'refund_processing');
                }
            }
        });
        try {
            DB::transaction(function () use ($id): void {
                $bookingId = DB::table('rt_cancellation_requests')->where('id', $id)->value('booking_id');
                $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
                $request = $this->locked($id, $bookingId);
                if ($request->workflow_version === null || $request->refund_status !== 'processing') {
                    return;
                }
                if ($request->supplier_refund_cents <= 0 || $request->supplier_currency !== trim($booking->currency)) {
                    throw new \LogicException('Verified supplier refund is required.');
                }
                $this->wallet->refund($booking, $request);
                $this->update($id, [
                    'refund_status' => 'completed', 'settled_refund_cents' => $request->approved_refund_cents,
                    'refund_settled_at' => now(),
                ]);
                $this->activity->record($id, 'refund_completed');
                \App\Services\Notifications\BusinessNotificationService::booking($booking, 'refunded', $id, (int) $request->approved_refund_cents);
                if ($booking->channel === 'b2b' && $booking->company_id) {
                    \App\Services\Notifications\BusinessNotificationService::finance((string) $booking->company_id, 'wallet_refund', (int) $request->approved_refund_cents, 'refund:'.$id, $bookingId);
                }
                // The single customer outcome email is queued only after the wallet credit commits.
                $this->activity->outcome($id, 'cancelled_refunded');
            });
        } catch (Throwable $error) {
            DB::transaction(function () use ($id, $error): void {
                if ($this->locked($id)->refund_status === 'processing') {
                    $this->update($id, ['refund_status' => 'failed']);
                    $this->activity->record($id, 'refund_failed', details: ['error_type' => get_class($error)]);
                    $this->activity->adminAction($id, 'refund_recovery');
                }
            });
        }
    }

    public function recheckCancellation(string $bookingId, string $id, int $actor): void
    {
        $request = DB::table('rt_cancellation_requests')->where('id', $id)->where('booking_id', $bookingId)->firstOrFail();
        abort_unless($request->workflow_version !== null && in_array($request->status, ['pending_supplier', 'manual_review'], true)
            && ($request->sent_at !== null || ($request->status === 'manual_review' && DeferredPayments::unpaid($bookingId))), 409);

        try {
            $this->reconcile($request, $actor);
        } catch (Throwable $error) {
            Log::warning('Cancellation status recheck deferred.', ['request_id' => $id, 'error_type' => get_class($error)]);
            abort(503, 'Cancellation status could not be verified. Try the status check again later.');
        }
    }

    public function reconcile(object $request, ?int $actor = null): void
    {
        if ($request->supplier_confirmed_at) {
            $this->settle($request->id);

            return;
        }
        // An unpaid cancellation may be verified without having been sent (e.g. cancelled in the supplier portal).
        $unpaid = DeferredPayments::unpaid($request->booking_id);
        if (!in_array($request->status, ['pending_supplier', 'manual_review'], true)
            || ($request->sent_at === null && !($unpaid && $request->status === 'manual_review'))) {
            return;
        }

        try {
            $order = $this->supplier->info($this->supplier->partner($request->booking_id));
        } catch (Throwable $error) {
            $this->recordUnresolvedCheck($request->id, $actor, 'lookup_failed');
            throw $error;
        }

        $status = $order['status'] ?? null;
        if ($status === 'cancelled') {
            $this->confirm($request->id, $order, $actor);
            $this->settleApproved($request->id);

            return;
        }

        $result = json_decode($request->supplier_result ?? 'null', true);
        $definitiveRejection = $status === 'rejected' || ($status === 'completed'
            && in_array($result['error'] ?? null, ['order_not_cancellable', 'sandbox_restriction'], true));
        if (!$definitiveRejection) {
            $this->recordUnresolvedCheck($request->id, $actor, 'cancellation_unconfirmed');

            return;
        }

        if ($unpaid) {
            $this->keepUnderVerification($request->id, 'supplier_refused', ['supplier_status' => $status], $actor);

            return;
        }

        DB::transaction(function () use ($request, $actor, $status): void {
            $locked = $this->locked($request->id);
            if (!$locked->supplier_confirmed_at && in_array($locked->status, ['pending_supplier', 'manual_review'], true)) {
                $this->update($request->id, ['status' => 'rejected', 'refund_status' => null, 'completed_at' => now()]);
                $this->activity->record($request->id, 'cancellation_rejected', $actor, details: ['supplier_status' => $status]);
                $this->activity->outcome($request->id, 'rejected');
            }
        });
    }

    private function recordUnresolvedCheck(string $id, ?int $actor, string $reason): void
    {
        DB::transaction(function () use ($id, $actor, $reason): void {
            $request = $this->locked($id);
            if (!in_array($request->status, ['pending_supplier', 'manual_review'], true) || $request->supplier_confirmed_at) {
                return;
            }

            // An unconfirmed dispatch may already have reached the supplier. Recheck only.
            if ($request->status === 'pending_supplier' && \Illuminate\Support\Carbon::parse($request->sent_at)->lte(now()->subMinutes(15))) {
                $this->update($id, ['status' => 'manual_review']);
                $this->activity->record($id, 'supplier_confirmation_review', $actor, details: ['reason' => $reason]);
                DeferredPayments::unpaid($request->booking_id)
                    ? app(DeferredPaymentOutbox::class)->alert($request->booking_id, 'supplier_unconfirmed')
                    : $this->activity->adminAction($id, 'supplier_review');
            } elseif ($actor !== null) {
                $this->activity->record($id, 'supplier_confirmation_rechecked', $actor, details: ['reason' => $reason]);
            }
        });
    }

    /**
     * Records the unpaid cancellation of a confirmed booking at the payment deadline. Runs inside the expiry
     * transaction (booking and deferred payment locked) and sends nothing. Reuses an existing request.
     */
    public function openForExpiry(object $booking, object $deferred): string
    {
        $existing = DB::table('rt_cancellation_requests')->where('booking_id', $booking->id)->latest('created_at')->latest('id')->first();
        if ($existing !== null) {
            return $existing->id;
        }
        $id = (string) Str::uuid();
        $evidence = json_decode($deferred->policy_evidence, true);
        $terms = ['verified' => true, 'type' => 'free_cancellation', 'currency' => trim($deferred->currency), 'paid_cents' => 0,
            'free_cancellation_until' => DeferredPayments::iso(DeferredPayments::time($deferred->deadline_at)), 'timezone' => 'UTC',
            'estimated_cancellation_charge_cents' => 0, 'estimated_refund_cents' => 0, 'origin' => 'payment_deadline'];
        DB::table('rt_cancellation_requests')->insert([
            'id' => $id, 'booking_id' => $booking->id, 'status' => 'pending_supplier', 'source' => 'payment_deadline',
            // The column requires a user; the acceptance of automatic cancellation came from the booking creator.
            'requested_by' => $deferred->accepted_by, 'reason' => 'Payment deadline passed without payment.',
            'currency' => trim($deferred->currency), 'workflow_version' => B2BBookingRefundService::SELLING_PRICE_WORKFLOW,
            'royal_policy_snapshot' => json_encode($terms, JSON_THROW_ON_ERROR),
            'accepted_supplier_policy' => json_encode($evidence['policy'] ?? null, JSON_THROW_ON_ERROR),
            'accepted_at' => $deferred->accepted_at, 'paid_cents' => 0, 'refund_status' => 'not_applicable',
            'sent_at' => null, 'created_at' => now(),
        ]);
        $this->activity->record($id, 'payment_deadline_expired', null, null, ['deadline_at' => $terms['free_cancellation_until']]);

        return $id;
    }

    /** A customer request that was never sent joins the automatic unpaid path once the deadline passes. */
    public function escalateAtDeadline(string $bookingId, string $id): void
    {
        DB::transaction(function () use ($bookingId, $id): void {
            DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            $request = $this->locked($id, $bookingId);
            $unsent = $request->sent_at === null && in_array($request->status, ['pending_admin', 'awaiting_acceptance'], true);
            if ($unsent) {
                $this->update($id, ['status' => 'pending_supplier']);
                $this->activity->record($id, 'payment_deadline_expired');
            }
            app(DeferredPayments::class)->progress($bookingId, ['release_state' => $unsent ? 'dispatch_pending' : 'verifying',
                'attempts' => 0, 'next_attempt_at' => null]);
        });
    }

    /**
     * Sends an unpaid cancellation once. A read-only lookup must first show the booking and its current free
     * cancellation; the claim (sent_at) commits before the request, so a crash or timeout is only reconciled.
     */
    public function dispatchUnpaid(string $id): bool
    {
        $bookingId = DB::table('rt_cancellation_requests')->where('id', $id)->value('booking_id');
        $key = $this->supplier->partner($bookingId);
        $order = $this->supplier->info($key);
        if (($order['status'] ?? null) === 'cancelled') {
            $this->confirm($id, $order);

            return true;
        }
        $policy = RoyalCancellationPolicy::fromSupplier($order['cancellation_info'] ?? null);
        $claimed = DB::transaction(function () use ($id, $bookingId, $policy): ?bool {
            $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            $request = $this->locked($id, $bookingId);
            if ($request->status !== 'pending_supplier' || $request->sent_at !== null || $booking->status !== 'confirmed'
                || !DeferredPayments::unpaid($bookingId)) {
                return null;
            }
            $payments = app(DeferredPayments::class);
            $now = $payments->now();
            $terms = RoyalCancellationPolicy::freeCancellationEvidence($policy, trim($booking->currency), $now);
            if ($terms === null || $now->addSeconds(self::DISPATCH_SAFETY_SECONDS)->gte($terms['supplier_deadline'])) {
                return false;
            }
            $this->update($id, ['sent_at' => now()]);
            $payments->progress($bookingId, ['release_state' => 'verifying', 'attempts' => 0, 'next_attempt_at' => now()->addMinutes(5)]);
            $this->activity->record($id, 'pending_supplier');

            return true;
        });
        if ($claimed === false) {
            $this->keepUnderVerification($id, 'safety_window_missed');
        } elseif ($claimed === true) {
            $this->dispatch($id, $key);
        }

        return $claimed === true;
    }

    /** The supplier stayed unreachable until free cancellation ended: stop trying to send and hand over to Royal. */
    public function blockUnsafeDispatch(string $id): void
    {
        $request = DB::table('rt_cancellation_requests')->where('id', $id)->firstOrFail();
        $cutoff = DB::table('rt_booking_deferred_payments')->where('booking_id', $request->booking_id)->value('supplier_deadline_at');
        if ($request->sent_at === null && $request->status === 'pending_supplier'
            && app(DeferredPayments::class)->now()->addSeconds(self::DISPATCH_SAFETY_SECONDS)->gte(DeferredPayments::time($cutoff))) {
            $this->keepUnderVerification($id, 'safety_window_missed');
        }
    }

    /** Unpaid cancellation without a definitive outcome: Royal review, no customer "declined" notice, no payment. */
    private function keepUnderVerification(string $id, string $reason, array $details = [], ?int $actor = null): void
    {
        DB::transaction(function () use ($id, $reason, $details, $actor): void {
            $bookingId = DB::table('rt_cancellation_requests')->where('id', $id)->value('booking_id');
            DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            $request = $this->locked($id, $bookingId);
            if ($request->supplier_confirmed_at || !in_array($request->status, ['pending_supplier', 'manual_review'], true)) {
                return;
            }
            if ($request->status !== 'manual_review' || $actor !== null) {
                $this->update($id, ['status' => 'manual_review']);
                $this->activity->record($id, 'unpaid_cancellation_review', $actor, details: ['reason' => $reason] + $details);
            }
            app(DeferredPayments::class)->progress($bookingId, ['release_state' => 'verifying']);
            app(DeferredPaymentOutbox::class)->alert($bookingId, $reason);
        });
    }

    /** Settles an automatically approved refund now; on any problem the scheduled reconciliation retries. */
    private function settleApproved(string $id): void
    {
        if (!in_array(DB::table('rt_cancellation_requests')->where('id', $id)->value('refund_status'), ['full_approved', 'partial_approved'], true)) {
            return;
        }
        try {
            $this->settle($id);
        } catch (Throwable $error) {
            Log::warning('Approved cancellation refund deferred to reconciliation.', ['request_id' => $id, 'error_type' => get_class($error)]);
        }
    }

    private function locked(string $id, ?string $bookingId = null): object
    {
        return DB::table('rt_cancellation_requests')->where('id', $id)
            ->when($bookingId, fn ($query) => $query->where('booking_id', $bookingId))
            ->lockForUpdate()->firstOrFail();
    }

    private function update(string $id, array $values): void
    {
        DB::table('rt_cancellation_requests')->where('id', $id)->update($values);
    }
}
