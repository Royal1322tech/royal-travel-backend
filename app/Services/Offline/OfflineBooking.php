<?php

namespace App\Services\Offline;

use App\Modules\Bookings\Models\Booking;
use App\Services\Bookings\B2BBookingRefundService;
use App\Services\Bookings\B2BConfirmationInvoice;
use App\Services\Bookings\CustomerDirectoryService;
use App\Services\Bookings\Deferred\DeferredPaymentOutbox;
use App\Services\Bookings\Deferred\DeferredPayments;
use App\Services\Bookings\RoyalCancellationPolicy;
use App\Services\Finance\B2BWalletReservationService;
use App\Services\Loyalty\B2BLoyaltyService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class OfflineBooking
{
    private function canonical(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }
        foreach ($data as &$value) {
            if (is_array($value)) {
                $value = $this->canonical($value);
            }
        }

        return $data;
    }

    public function owned(string $id, string $company, int $user): object
    {
        return DB::table('rt_bookings as b')->join('rt_orders as o', 'o.id', '=', 'b.order_id')
            ->where('b.id', $id)->where('b.source', 'offline')->where('b.company_id', $company)->where('o.company_id', $company)
            ->where('o.created_by', $user)->select('b.*')->firstOrFail();
    }

    public function submit(string $company, int $user, array $data, string $key): array
    {
        // Omitted and explicit pay_now are the same legacy request; pay_later and bank_transfer remain distinct in the hash.
        $payLater = ($data['payment_mode'] ?? 'pay_now') === 'pay_later';
        $bankTransfer = ($data['payment_mode'] ?? 'pay_now') === 'bank_transfer';
        if (! $payLater && ! $bankTransfer) {
            unset($data['payment_mode']);
        }
        $data = $this->canonical($data);
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($company, $user, $data, $key, $hash, $payLater, $bankTransfer) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['offline-submit:'.$company.':'.$user.':'.$key]);
            $old = DB::table('rt_offline_bookings as d')->join('rt_bookings as b', 'b.id', '=', 'd.booking_id')
                ->join('rt_orders as o', 'o.id', '=', 'b.order_id')->where('b.company_id', $company)->where('o.created_by', $user)
                ->where('d.request_key', $key)->select('d.*')->first();
            if ($old) {
                abort_unless(hash_equals($old->request_hash, $hash), 409, 'Idempotency key conflict.');

                return $this->status($old->booking_id);
            }
            $quote = DB::table('rt_offline_quotes')->where('id', $data['quote_token'])->where('company_id', $company)
                ->where('user_id', $user)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('rt_offline_bookings')->where('quote_id', $quote->id)->exists(), 409, 'Quote already submitted.');
            abort_unless(now()->lt($quote->expires_at), 409, 'OFFLINE_QUOTE_EXPIRED');
            $s = json_decode($quote->snapshot, true, flags: JSON_THROW_ON_ERROR);
            DB::table('rt_offline_offers')->where('id', $s['offer_id'])->lockForUpdate()->firstOrFail();
            $current = app(OfflineCatalog::class)->calculate($company, ['offer_id' => $s['offer_id'], 'checkin' => $s['checkin'],
                'checkout' => $s['checkout'], 'rooms' => $s['rooms'], 'residency' => $s['residency']]);
            abort_unless($current['offer_version'] === $s['offer_version'] && $current['total_cents'] === $s['total_cents']
                && $current['net_cents'] === $s['net_cents'], 409, 'OFFLINE_QUOTE_CHANGED');
            abort_unless((int) $data['accepted_total_minor'] === $s['total_cents'] && (int) $data['accepted_policy_version'] === $s['offer_version'], 409, 'Quote acceptance mismatch.');
            foreach ($s['rooms'] as $index => $room) {
                $guests = collect($data['guests'])->where('room_index', $index);
                $ages = $guests->where('guest_type', 'child')->pluck('age')->sort()->values()->all();
                $expected = $room['children'];
                sort($expected);
                abort_unless($guests->where('guest_type', 'adult')->count() === $room['adults'] && $ages === $expected, 422, 'Guest distribution must match quote.');
            }
            abort_unless(count($data['guests']) === array_sum(array_map(fn ($r) => $r['adults'] + count($r['children']), $s['rooms']))
                && collect($data['guests'])->where('is_lead', true)->count() === 1, 422, 'Invalid guest list.');
            $customer = isset($data['customer_id'])
                ? app(CustomerDirectoryService::class)->findForBooking($data['customer_id'], $company)
                : app(CustomerDirectoryService::class)->create($company, $user, $data['customer']);
            $order = (string) Str::uuid();
            $id = (string) Str::uuid();
            $total = bcdiv((string) $s['total_cents'], '100', 2);
            DB::table('rt_orders')->insert(['id' => $order, 'order_no' => 'ORD-'.strtoupper(Str::random(16)), 'channel' => 'b2b',
                'company_id' => $company, 'customer_id' => $customer->id, 'created_by' => $user, 'status' => 'draft', 'currency' => 'USD', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('rt_bookings')->insert(['id' => $id, 'order_id' => $order, 'booking_no' => 'HTL-'.strtoupper(Str::random(16)),
                'source' => 'offline', 'service_type' => 'hotel', 'channel' => 'b2b', 'company_id' => $company, 'customer_id' => $customer->id,
                'status' => 'draft', 'currency' => 'USD', 'approved_total' => $total, 'selling_price_wallet' => true, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('rt_hotel_booking_details')->insert(['booking_id' => $id, 'hotel_id' => $s['property_id'], 'hotel_name' => $s['hotel_name'],
                'room_name' => $s['room_name'], 'meal_code' => $s['board'], 'check_in' => $s['checkin'], 'check_out' => $s['checkout'], 'rooms_count' => count($s['rooms'])]);
            DB::table('rt_booking_supplier_contacts')->insert(['booking_id' => $id, 'email_encrypted' => Crypt::encryptString($data['contact_email']),
                'phone_encrypted' => Crypt::encryptString($data['contact_phone']), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($data['guests'] as $g) {
                DB::table('rt_booking_guests')->insert(['id' => (string) Str::uuid(), 'booking_id' => $id] + array_intersect_key($g, array_flip(['first_name', 'last_name', 'guest_type', 'room_index', 'age', 'nationality_code', 'is_lead'])));
            }
            $cost = bcdiv((string) $s['net_cents'], '100', 2);
            $buy = $s['pricing']['company_buy_price'];
            DB::table('rt_booking_price_snapshots')->insert(['id' => (string) Str::uuid(), 'booking_id' => $id, 'version' => 1, 'currency' => 'USD',
                'supplier_cost' => $cost, 'admin_markup' => bcsub($buy, $cost, 2), 'company_markup' => bcsub($total, $buy, 2),
                'discount_amount' => 0, 'fee_amount' => 0, 'tax_amount' => 0, 'customer_total' => $total, 'approved_by' => $user, 'approved_at' => now(), 'created_at' => now()]);
            $s['special_requests'] = $data['special_requests'] ?? null;
            $s['payment_method'] = $bankTransfer ? 'bank_transfer' : 'wallet';
            DB::table('rt_offline_bookings')->insert(['booking_id' => $id, 'quote_id' => $quote->id, 'request_key' => $key, 'request_hash' => $hash,
                'fulfillment' => 'pending', 'payment' => $payLater ? 'unpaid' : ($bankTransfer ? 'awaiting_transfer' : 'held'), 'snapshot' => json_encode($s, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
            if ($payLater) {
                app(DeferredPayments::class)->accept($id, $user, 'offline', self::policyRecord($s));
            } elseif (! $bankTransfer) {
                app(B2BWalletReservationService::class)->reserve($id);
            }
            DB::table('rt_bookings')->where('id', $id)->update(['status' => 'pending', 'updated_at' => now()]);
            $this->event($id, $user, 'submitted', $bankTransfer ? 'Awaiting verified bank transfer.' : 'Pending Royal confirmation.');

            return $this->status($id);
        }, 3);
    }

    public function status(string $id): array
    {
        $b = DB::table('rt_bookings')->where('id', $id)->where('source', 'offline')->firstOrFail();
        $d = DB::table('rt_offline_bookings')->where('booking_id', $id)->firstOrFail();
        $s = json_decode($d->snapshot, true);

        return ['booking_id' => $id, 'booking_no' => $b->booking_no, 'source' => 'offline', 'status' => $b->status,
            'confirmation_state' => null, 'confirmed_at' => $b->confirmed_at ? Carbon::parse($b->confirmed_at)->toISOString() : null,
            'fulfillment_status' => $d->fulfillment, 'payment_status' => $d->payment, 'cancellation_status' => $d->cancellation,
            'refund_status' => $d->refund, 'approved_refund_minor' => $d->approved_refund_cents === null ? null : (int) $d->approved_refund_cents,
            'settled_refund_minor' => $d->settled_refund_cents === null ? null : (int) $d->settled_refund_cents,
            'hotel_name' => $s['hotel_name'], 'check_in' => $s['checkin'], 'check_out' => $s['checkout'], 'rooms_count' => count($s['rooms']),
            'room_name' => $s['room_name'], 'board' => $s['board'], 'payment_method' => $s['payment_method'] ?? 'wallet', 'total_minor' => $s['total_cents'], 'currency' => 'USD', 'hotel_confirmation_reference' => $d->hotel_reference,
            'special_requests' => $s['special_requests'] ? ['text' => $s['special_requests'], 'delivery_status' => 'operations_follow_up',
                'hotel_confirmed' => false, 'disclaimer' => 'Special requests are subject to availability and hotel confirmation.'] : null,
            'free_cancellation_until' => $s['royal_deadline'],
            'guests' => $this->bookingGuests($id),
            'payment' => app(DeferredPayments::class)->project($id, (int) DB::table('rt_orders')->where('id', $b->order_id)->value('created_by'))];
    }

    private function bookingGuests(string $id): array
    {
        return DB::table('rt_booking_guests')->where('booking_id', $id)
            ->orderBy('room_index')->orderByDesc('is_lead')->orderBy('last_name')->orderBy('id')
            ->get(['first_name', 'last_name', 'guest_type', 'is_lead', 'room_index', 'age', 'nationality_code'])
            ->map(fn ($guest) => [
                'first_name' => $guest->first_name, 'last_name' => $guest->last_name,
                'guest_type' => $guest->guest_type, 'is_lead' => (bool) $guest->is_lead,
                'room_index' => $guest->room_index === null ? null : (int) $guest->room_index,
                'age' => $guest->age === null ? null : (int) $guest->age,
                'nationality_code' => $guest->nationality_code,
            ])->all();
    }

    /** Hold an approved linked transfer without contacting a supplier. */
    public function transferApproved(string $id, string $company, int $actor, int $creditCents): string
    {
        return DB::transaction(function () use ($id, $company, $actor, $creditCents): string {
            [$booking, $offline] = $this->locked($id);
            abort_unless($booking->company_id === $company, 404);
            if ($booking->status === 'confirmed' && $offline->payment === 'captured') {
                return 'confirmed';
            }
            if ($offline->payment === 'held') {
                return 'awaiting_royal_confirmation';
            }
            if ($booking->status !== 'pending' || $offline->payment !== 'awaiting_transfer') {
                return 'booking_closed';
            }
            abort_unless((int) bcmul((string) $booking->approved_total, '100', 0) === $creditCents, 409, 'OFFLINE_PAYMENT_AMOUNT_MISMATCH');
            app(B2BWalletReservationService::class)->reserve($id);
            DB::table('rt_offline_bookings')->where('booking_id', $id)->update([
                'payment' => 'held', 'fulfillment' => 'under_confirmation', 'updated_at' => now(),
            ]);
            $this->event($id, $actor, 'transfer_approved', 'Verified bank transfer credited to wallet; booking hold placed.');

            return 'awaiting_royal_confirmation';
        }, 3);
    }

    private function locked(string $id): array
    {
        $b = DB::table('rt_bookings')->where('id', $id)->where('source', 'offline')->lockForUpdate()->firstOrFail();
        $d = DB::table('rt_offline_bookings')->where('booking_id', $id)->lockForUpdate()->firstOrFail();

        return [$b, $d, json_decode($d->snapshot, true, flags: JSON_THROW_ON_ERROR)];
    }

    public function decide(string $id, int $actor, array $data): void
    {
        DB::transaction(function () use ($id, $actor, $data) {
            [$b,$d,$s] = $this->locked($id);
            $deferred = DeferredPayments::exists($id);
            $action = $data['action'];
            $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            if (in_array($d->fulfillment, ['confirmed', 'rejected'], true) && in_array($action, ['confirm', 'reject'])) {
                abort_unless($d->decision_hash === $hash, 409, 'Booking already decided.');

                return;
            }
            if ($action === 'note') {
                $this->event($id, $actor, 'internal_note', $data['reason']);

                return;
            }
            abort_if($d->cancellation === 'release_pending', 409, 'Payment is closed. Record the hotel release instead.');
            abort_unless($b->status === 'pending' && in_array($d->fulfillment, ['pending', 'under_confirmation']), 409, 'Booking cannot be decided.');
            if (in_array($action, ['under_confirmation', 'confirm'], true) && ! $deferred) {
                abort_unless($d->payment === 'held', 409, 'OFFLINE_PAYMENT_NOT_HELD');
            }
            if ($action === 'under_confirmation') {
                if ($d->fulfillment === 'under_confirmation') {
                    return;
                }
                DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['fulfillment' => 'under_confirmation', 'updated_at' => now()]);
            } elseif ($action === 'reject') {
                DB::table('rt_bookings')->where('id', $id)->update(['status' => 'failed', 'updated_at' => now()]);
                if ($deferred) {
                    app(DeferredPayments::class)->close($id, 'void', 'booking_rejected', 'completed');
                } else {
                    if ($d->payment === 'held') {
                        app(B2BWalletReservationService::class)->release($id);
                    }
                }
                DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['fulfillment' => 'rejected', 'payment' => $deferred ? 'unpaid' : ($d->payment === 'held' ? 'released' : 'not_applicable'), 'decision_hash' => $hash, 'updated_at' => now()]);
            } else {
                abort_unless($action === 'confirm' && ! empty($data['hotel_reference']), 422, 'Hotel confirmation reference required.');
                if ($deferred) {
                    abort_unless(($data['hotel_terms_verified'] ?? null) === true, 422, 'Verify that the hotel honours the accepted free-cancellation terms.');
                    app(DeferredPayments::class)->assertCommittable($id, 'offline',
                        self::policyRecord(app(OfflineCatalog::class)->currentTerms($s['offer_id'])));
                }
                // Match existing wallet lock order before acquiring room-night locks.
                DB::table('rt_companies')->where('id', $b->company_id)->lockForUpdate()->firstOrFail();
                DB::table('rt_b2b_finance_accounts')->where('company_id', $b->company_id)->lockForUpdate()->firstOrFail();
                foreach ($s['dates'] as $date) {
                    $q = DB::table('rt_offline_inventory')->where('room_id', $s['room_id'])->where('date', $date);
                    $stock = $q->lockForUpdate()->first();
                    abort_unless($stock && $stock->remaining >= count($s['rooms']), 409, 'OFFLINE_INVENTORY_UNAVAILABLE');
                    DB::table('rt_offline_inventory')->where('room_id', $s['room_id'])->where('date', $date)->decrement('remaining', count($s['rooms']));
                }
                DB::table('rt_bookings')->where('id', $id)->update(['status' => 'confirmed', 'confirmed_at' => now(), 'updated_at' => now()]);
                if ($deferred) {
                    app(DeferredPayments::class)->progress($id, ['stock_allocated_at' => now()]);
                    app(DeferredPaymentOutbox::class)->confirmedUnpaid($id);
                } else {
                    app(B2BWalletReservationService::class)->capture($id);
                    app(B2BLoyaltyService::class)->earn($id);
                }
                DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['fulfillment' => 'confirmed', 'payment' => $deferred ? 'unpaid' : 'captured',
                    'hotel_reference' => $data['hotel_reference'], 'decision_hash' => $hash, 'updated_at' => now()]);
            }
            if ($action === 'confirm' && ! $deferred) {
                // Issue the original invoice atomically with capture, even if cancellation wins a later delivery race.
                app(B2BConfirmationInvoice::class)->record(Booking::findOrFail($id));
            }
            $this->event($id, $actor, $action, $data['reason'] ?? null);
        }, 3);
    }

    public function policy(string $id): array
    {
        $s = json_decode(DB::table('rt_offline_bookings')->where('booking_id', $id)->value('snapshot'), true, flags: JSON_THROW_ON_ERROR);

        return RoyalCancellationPolicy::evaluate(self::policyRecord($s), $s['net_cents'], 'USD');
    }

    /** Contract terms in the shared policy record shape. */
    public static function policyRecord(array $s): array
    {
        $tiers = array_map(fn ($tier) => ['start_at' => $tier['start_at'] ?? null, 'end_at' => $tier['end_at'] ?? null,
            'penalty' => ['amount' => bcdiv((string) $tier['penalty_cents'], '100', 2), 'currency_code' => 'USD']], $s['policy']['tiers'] ?? []);

        return ['verified' => $s['supplier_deadline'] !== null || $tiers !== [],
            'royal_deadline' => $s['royal_deadline'], 'supplier_deadline' => $s['supplier_deadline'],
            'supplier_policy' => json_encode(['policies' => $tiers])];
    }

    public function preview(string $id): array
    {
        $state = $this->status($id);
        $policy = $this->policy($id);
        unset($policy['penalty']);
        $out = $policy + ['booking_status' => $state['status'], 'currency' => 'USD', 'requires_admin_approval' => $state['status'] === 'confirmed',
            'estimated_cancellation_charge_cents' => null, 'estimated_refund_cents' => DeferredPayments::unpaid($id) ? 0 : null,
            'can_request_cancellation' => in_array($state['status'], ['pending', 'confirmed'], true) && $state['cancellation_status'] === null,
            'terms' => json_decode(DB::table('rt_offline_bookings')->where('booking_id', $id)->value('snapshot'), true)['policy']['public_terms'] ?? null];

        return $out + ['preview_token' => hash_hmac('sha256', json_encode([$id, $out], JSON_THROW_ON_ERROR), (string) config('app.key'))];
    }

    public function cancel(string $id, int $actor, string $reason, bool $accept, ?string $token = null): array
    {
        return DB::transaction(function () use ($id, $actor, $reason, $accept, $token) {
            [$b,$d] = $this->locked($id);
            if ($b->status === 'cancelled') {
                return $this->status($id);
            }
            if ($b->status === 'pending') {
                if (DeferredPayments::exists($id)) {
                    if ($d->cancellation === 'release_pending') {
                        return $this->status($id);
                    }
                    if (app(DeferredPayments::class)->locked($id)->state === 'unpaid' && $d->fulfillment === 'under_confirmation') {
                        // Royal may already have a hotel commitment: verify its release before closing.
                        $this->requireRelease($id, $actor, 'void', 'customer_cancellation', $reason);

                        return $this->status($id);
                    }
                    app(DeferredPayments::class)->close($id, 'void', 'customer_cancellation', 'completed');
                    DB::table('rt_bookings')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
                    DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['fulfillment' => 'cancelled',
                        'cancellation' => 'completed', 'refund' => 'not_applicable', 'updated_at' => now()]);
                    $this->event($id, $actor, 'cancelled_pending', $reason);

                    return $this->status($id);
                }
                DB::table('rt_bookings')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
                if ($d->payment === 'held') {
                    app(B2BWalletReservationService::class)->release($id);
                }
                DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['fulfillment' => 'cancelled', 'payment' => $d->payment === 'held' ? 'released' : 'not_applicable',
                    'cancellation' => 'completed', 'refund' => 'not_applicable', 'updated_at' => now()]);
                $this->event($id, $actor, 'cancelled_pending', $reason);
            } else {
                abort_unless($b->status === 'confirmed' && $accept, 422, 'Accept the cancellation terms.');
                if (in_array($d->cancellation, ['pending_admin_approval', 'release_pending'], true)) {
                    return $this->status($id);
                }
                abort_unless($d->cancellation === null, 409, 'Cancellation already reviewed.');
                abort_unless(is_string($token) && hash_equals($this->preview($id)['preview_token'], $token), 409, 'OFFLINE_CANCELLATION_TERMS_CHANGED');
                if (DeferredPayments::unpaid($id)) {
                    // Free and unpaid: nothing to approve or refund, only the hotel release must be verified.
                    $this->requireRelease($id, $actor, 'void', 'customer_cancellation', $reason);

                    return $this->status($id);
                }
                DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['cancellation' => 'pending_admin_approval', 'refund' => 'pending_review', 'updated_at' => now()]);
                $this->event($id, $actor, 'cancellation_requested', $reason, ['accepted_policy' => $this->preview($id), 'accepted_at' => now()->toISOString()]);
            }

            return $this->status($id);
        }, 3);
    }

    public function cancelDecision(string $id, int $actor, array $data): void
    {
        DB::transaction(function () use ($id, $actor, $data) {
            [$b,$d,$s] = $this->locked($id);
            if ($data['action'] === 'restock') {
                $deferred = app(DeferredPayments::class)->locked($id);
                // Paid bookings keep the existing proof of allocation (captured payment). Unpaid ones need the
                // recorded stock allocation and a verified hotel release.
                abort_unless($b->status === 'cancelled' && ($d->payment === 'captured'
                    || ($deferred?->stock_allocated_at !== null && $deferred->hotel_released_at !== null)), 409, 'Confirmed cancellation required.');
                if ($d->restocked) {
                    return;
                }
                foreach ($s['dates'] as $date) {
                    abort_unless($date >= now($s['timezone'])->toDateString(), 422, 'Cannot restock past nights.');
                    $q = DB::table('rt_offline_inventory')->where('room_id', $s['room_id'])->where('date', $date);
                    $q->lockForUpdate()->firstOrFail();
                    DB::table('rt_offline_inventory')->where('room_id', $s['room_id'])->where('date', $date)->increment('remaining', count($s['rooms']));
                }
                DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['restocked' => true]);
                $this->event($id, $actor, 'restocked', $data['reason']);

                return;
            }
            if ($data['action'] === 'refund_retry') {
                abort_unless($d->cancellation === 'approved' && $d->refund === 'failed', 409);

                return;
            }
            if ($data['action'] === 'cancel_approve' && $d->cancellation === 'approved') {
                abort_unless((int) $d->approved_refund_cents === (int) ($data['refund_minor'] ?? -1) && $d->refund_reason === ($data['reason'] ?? null), 409, 'Cancellation already decided.');

                return;
            }
            if ($data['action'] === 'cancel_reject' && $d->cancellation === 'rejected') {
                return;
            }
            abort_unless($b->status === 'confirmed' && $d->cancellation === 'pending_admin_approval', 409, 'Cancellation is not pending review.');
            if ($data['action'] === 'cancel_reject') {
                DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['cancellation' => 'rejected', 'refund' => 'not_applicable']);
                $this->event($id, $actor, 'cancellation_rejected', $data['reason']);

                return;
            }
            $paid = app(B2BBookingRefundService::class)->paid($b);
            $amount = (int) $data['refund_minor'];
            abort_unless($paid !== null && $amount >= 0 && $amount <= $paid, 422, 'Refund exceeds verified wallet capture.');
            // Ambiguous net-penalty/markup allocation is explicitly reviewed, never derived.
            abort_unless(! empty($data['reason']) && ! empty($data['evidence']), 422, 'Authorized settlement reason and evidence required.');
            DB::table('rt_bookings')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['fulfillment' => 'cancelled', 'cancellation' => 'approved',
                'refund' => $amount > 0 ? 'approved' : 'completed', 'approved_refund_cents' => $amount, 'settled_refund_cents' => $amount === 0 ? 0 : null,
                'refund_actor' => $actor, 'refund_reason' => $data['reason'], 'updated_at' => now()]);
            app(B2BLoyaltyService::class)->settle($id);
            $this->event($id, $actor, 'cancellation_approved', $data['reason'], ['evidence' => $data['evidence'], 'approved_refund_minor' => $amount]);
        }, 3);
        if (in_array($data['action'], ['cancel_approve', 'refund_retry'], true)) {
            $this->settle($id, $data['action'] === 'refund_retry');
        }
    }

    /** Deadline passed without payment. Called by the expiry processor with no network work. */
    public function expireUnpaid(string $id): bool
    {
        return DB::transaction(function () use ($id) {
            [$b,$d] = $this->locked($id);
            $payments = app(DeferredPayments::class);
            $row = $payments->locked($id);
            if ($row === null || $row->state !== 'unpaid' || $payments->now()->lt(DeferredPayments::time($row->deadline_at))) {
                return false;
            }
            $note = 'Payment deadline passed without payment.';
            if ($b->status === 'pending' && $d->fulfillment === 'pending') {
                // Royal never started hotel confirmation, so there is no commitment and no stock to release.
                $payments->close($id, 'expired', 'payment_deadline', 'completed');
                DB::table('rt_bookings')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
                DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['fulfillment' => 'cancelled',
                    'cancellation' => 'completed', 'refund' => 'not_applicable', 'updated_at' => now()]);
                $this->event($id, $row->accepted_by, 'payment_expired', $note, ['system' => true]);
            } elseif (in_array($b->status, ['pending', 'confirmed'], true)) {
                $this->requireRelease($id, $row->accepted_by, 'expired', 'payment_deadline', $note, ['system' => true]);
            } else {
                $payments->close($id, 'expired', 'payment_deadline', 'completed');
            }

            return true;
        }, 3);
    }

    /** Closes payment and opens the hotel-release action. Booking status and stock stay unchanged. */
    private function requireRelease(string $id, int $actor, string $state, string $reason, string $note, array $details = []): void
    {
        app(DeferredPayments::class)->close($id, $state, $reason, 'hotel_release');
        DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['cancellation' => 'release_pending', 'refund' => 'not_applicable', 'updated_at' => now()]);
        $this->event($id, $actor, 'hotel_release_required', $note, $details);
        app(DeferredPaymentOutbox::class)->alert($id, 'hotel_release_required');
    }

    /** Royal Operations records what the hotel actually said. Only a verified release ends the booking. */
    public function hotelRelease(string $id, int $actor, array $data): void
    {
        DB::transaction(function () use ($id, $actor, $data) {
            [$b,$d] = $this->locked($id);
            $row = app(DeferredPayments::class)->locked($id);
            abort_unless($row !== null && in_array($row->state, ['expired', 'void'], true), 409, 'No unpaid hotel release is open.');
            if ($row->hotel_released_at !== null) {
                return;
            }
            abort_unless($row->release_state === 'hotel_release' && $d->cancellation === 'release_pending', 409, 'No unpaid hotel release is open.');
            if ($data['action'] === 'unresolved') {
                $this->event($id, $actor, 'hotel_release_unresolved', $data['reason']);
                app(DeferredPaymentOutbox::class)->alert($id, 'hotel_release_unresolved');

                return;
            }
            abort_unless($data['action'] === 'released' && ! empty($data['evidence']), 422, 'Hotel release evidence required.');
            app(DeferredPayments::class)->progress($id, ['release_state' => 'completed', 'hotel_released_at' => now(),
                'hotel_released_by' => $actor, 'hotel_release_evidence' => $data['evidence']]);
            DB::table('rt_bookings')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['fulfillment' => 'cancelled', 'cancellation' => 'completed', 'updated_at' => now()]);
            $this->event($id, $actor, 'hotel_released', $data['reason'], ['evidence' => $data['evidence']]);
        }, 3);
    }

    public function settle(string $id, bool $retry = false): void
    {
        try {
            DB::transaction(function () use ($id, $retry) {
                [$b,$d] = $this->locked($id);
                if ($d->refund !== 'approved' && ! ($retry && $d->refund === 'failed')) {
                    return;
                }
                app(B2BBookingRefundService::class)->refundOffline($b, $d);
                DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['refund' => 'completed', 'settled_refund_cents' => $d->approved_refund_cents, 'updated_at' => now()]);
                $this->event($id, $d->refund_actor, 'refund_completed', $d->refund_reason);
            }, 3);
        } catch (\Throwable $e) {
            DB::transaction(function () use ($id) {
                [$b,$d] = $this->locked($id);
                if ($d->refund === 'completed') {
                    return;
                }
                DB::table('rt_offline_bookings')->where('booking_id', $id)->update(['refund' => 'failed']);
                $this->event($id, $d->refund_actor, 'refund_failed', 'Settlement failed; authorized retry required.');
            });
        }
    }

    private function event(string $id, int $actor, string $action, ?string $note, array $details = []): void
    {
        $event = (string) Str::uuid();
        DB::table('rt_offline_events')->insert(['id' => $event, 'booking_id' => $id, 'actor_id' => $actor, 'action' => $action,
            'note' => $note, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now()]);
        DB::afterCommit(function () use ($event) {
            try {
                app(OfflineDelivery::class)->deliver($event);
            } catch (\Throwable) {
                Log::warning('Offline delivery deferred', ['event_id' => $event]);
            }
        });
    }
}
