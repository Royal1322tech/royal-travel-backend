<?php

namespace App\Services\Bookings;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Cancellation audit trail and mail outbox.
 *
 * Customer (booking contact) mail: ONE consolidated outcome email per cancellation request
 * ("customer_outcome"), queued only when the outcome is final (after wallet settlement for refunds).
 * The only other customer notice is "terms_changed", which asks for fresh acceptance. Intermediate
 * events (submitted, pending, approved, processing...) are audited without mail.
 *
 * Internal Royal mail: "admin_action_required" notices (and 24 h reminders) to the Royal inbox when a
 * request needs approval, supplier review, refund review or refund recovery.
 */
final class CancellationActivity
{
    private const OUTCOMES = [
        'cancelled_refunded' => 'Booking cancelled',
        'cancelled_no_refund' => 'Booking cancelled - no refund',
        'cancelled_refund_declined' => 'Booking cancelled',
        'rejected' => 'Cancellation request declined',
        'cancelled_unpaid' => 'Booking cancelled - no payment taken',
        'cancelled_payment_deadline' => 'Unpaid booking cancelled',
    ];

    private const ADMIN_ACTIONS = [
        'cancellation_approval' => 'Cancellation awaiting Royal approval',
        'supplier_review' => 'Supplier cancellation result needs review',
        'refund_review' => 'Cancellation refund awaiting Finance review',
        'refund_recovery' => 'Cancellation refund failed and needs recovery',
    ];

    /** Customer mail for rows queued before the consolidation (final outcomes only). */
    private const LEGACY_CUSTOMER_LABELS = [
        'cancellation_rejected' => 'Cancellation rejected',
        'non_refundable' => 'Non-refundable cancellation',
        'refund_rejected' => 'Booking cancelled',
        'refund_completed' => 'Booking cancelled',
    ];

    private const NOTICE_EVENTS = ['customer_outcome', 'terms_changed', 'admin_action_required', 'admin_action_reminder'];

    /** Audit an event (no mail unless it is a customer action notice). Call with the request row locked. */
    public function record(string $id, string $event, ?int $actor = null, ?string $reason = null, array $details = []): void
    {
        if ($event === 'terms_changed') {
            $this->insert($id, $event, $actor, $reason, $details, $this->customerRecipient($id), $this->customerFields($id));

            return;
        }
        $this->insert($id, $event, $actor, $reason, $details);
    }

    /** Queues the single customer outcome email for this request (idempotent under the request lock). */
    public function outcome(string $id, string $kind): void
    {
        if (!isset(self::OUTCOMES[$kind]) || $this->mailed($id, 'customer_outcome')) {
            return;
        }
        $this->insert($id, 'customer_outcome', null, null, ['outcome' => $kind], $this->customerRecipient($id), $this->customerFields($id));
    }

    /** Notifies the Royal inbox that a request needs action (coalesce outstanding notices for the same action). */
    public function adminAction(string $id, string $action): void
    {
        if (!isset(self::ADMIN_ACTIONS[$action]) || DB::table('rt_cancellation_events')->where('request_id', $id)
            ->where('event', 'admin_action_required')->where('details->action', $action)
            ->whereIn('mail_state', ['pending', 'sending', 'review'])->exists()) {
            return;
        }
        $this->insert($id, 'admin_action_required', null, null, ['action' => $action, 'mail' => ['internal' => true]], $this->royalRecipient());
    }

    /** Reminds the Royal inbox about requests still waiting after 24 h (at most once a day per request). */
    public function remindStale(int $limit): void
    {
        // Unpaid pay later cases have their own reminder to the configured Operations mailbox.
        $stale = Deferred\DeferredPayments::excludeUnpaid(DB::table('rt_cancellation_requests'), 'rt_cancellation_requests.booking_id')
            ->whereNotNull('workflow_version')
            ->where(fn ($query) => $query->whereIn('status', ['pending_admin', 'manual_review'])
                ->orWhereIn('refund_status', ['pending_review', 'failed']))
            ->where('created_at', '<=', now()->subDay())
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('rt_cancellation_events as e')
                ->whereColumn('e.request_id', 'rt_cancellation_requests.id')
                ->whereIn('e.event', ['admin_action_required', 'admin_action_reminder'])
                ->where('e.created_at', '>', now()->subDay()))
            ->orderBy('created_at')->limit($limit)->get(['id', 'status', 'refund_status']);
        foreach ($stale as $request) {
            DB::transaction(function () use ($request): void {
                $current = DB::table('rt_cancellation_requests')->where('id', $request->id)->lockForUpdate()->firstOrFail();
                $action = match (true) {
                    $current->status === 'pending_admin' => 'cancellation_approval',
                    $current->status === 'manual_review' => 'supplier_review',
                    $current->refund_status === 'failed' => 'refund_recovery',
                    $current->refund_status === 'pending_review' => 'refund_review',
                    default => null,
                };
                if ($action === null) {
                    return;
                }
                if (!DB::table('rt_cancellation_events')->where('request_id', $request->id)
                    ->whereIn('event', ['admin_action_required', 'admin_action_reminder'])->where('created_at', '>', now()->subDay())->exists()) {
                    $this->insert($request->id, 'admin_action_reminder', null, null, ['action' => $action, 'mail' => ['internal' => true]], $this->royalRecipient());
                }
            });
        }
    }

    public function deliverPending(int $limit): void
    {
        DB::table('rt_cancellation_events')->where('mail_state', 'sending')
            ->where('updated_at', '<', now()->subMinutes(15))
            ->update(['mail_state' => 'review', 'updated_at' => now()]);
        // Intermediate customer notices queued before the consolidation are never sent.
        DB::table('rt_cancellation_events')->where('mail_state', 'pending')
            ->whereNotIn('event', array_merge(self::NOTICE_EVENTS, array_keys(self::LEGACY_CUSTOMER_LABELS)))
            ->update(['mail_state' => 'suppressed', 'updated_at' => now()]);

        $ids = DB::table('rt_cancellation_events')->where('mail_state', 'pending')
            ->where('updated_at', '<=', now()->subMinute())->orderBy('updated_at')->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            $this->deliver($id);
        }
    }

    public function retryReviewed(int $id): bool
    {
        $event = DB::table('rt_cancellation_events')->where('id', $id);
        $claimed = (clone $event)->where('mail_state', 'review')->whereNotNull('recipient_encrypted')
            ->whereIn('event', array_merge(self::NOTICE_EVENTS, array_keys(self::LEGACY_CUSTOMER_LABELS)))
            ->update(['mail_state' => 'pending', 'updated_at' => now()]);
        if ($claimed !== 1) {
            return false;
        }
        $this->deliver($id);

        return $event->value('mail_state') === 'sent';
    }

    private function mailed(string $id, string $event): bool
    {
        return DB::table('rt_cancellation_events')->where('request_id', $id)->where('event', $event)->whereNotNull('mail_state')->exists();
    }

    private function insert(string $id, string $event, ?int $actor, ?string $reason, array $details, ?string $recipient = null, ?array $mail = null): void
    {
        if ($mail !== null) {
            $details['mail'] = $mail;
        }
        $isMail = isset($details['mail']);
        DB::table('rt_cancellation_events')->insert([
            'request_id' => $id, 'event' => $event,
            'actor_id' => $actor, 'reason' => $reason, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'recipient_encrypted' => $isMail ? $recipient : null,
            'mail_state' => $isMail ? ($recipient ? 'pending' : 'review') : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customerRecipient(string $id): ?string
    {
        $bookingId = DB::table('rt_cancellation_requests')->where('id', $id)->value('booking_id');

        return DB::table('rt_booking_supplier_contacts')->where('booking_id', $bookingId)->value('email_encrypted');
    }

    private function royalRecipient(): ?string
    {
        $inbox = (string) config('booking_mail.royal_inbox');

        return filter_var($inbox, FILTER_VALIDATE_EMAIL) ? Crypt::encryptString($inbox) : null;
    }

    /** Customer-safe fields captured when the notice is queued (amounts are re-read at render time). */
    private function customerFields(string $id): array
    {
        $request = DB::table('rt_cancellation_requests')->where('id', $id)->first();
        $booking = DB::table('rt_bookings')->where('id', $request->booking_id)->first();
        $stay = DB::table('rt_hotel_booking_details as d')->leftJoin('rt_hotels as h', 'h.id', '=', 'd.hotel_id')
            ->where('d.booking_id', $booking->id)->first(['h.name_en as hotel', 'd.hotel_name as stored_hotel', 'd.check_in', 'd.check_out']);
        $hid = DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $booking->id)->value('hid');
        // Name captured at draft time first; older bookings (null) use the existing lookup.
        $hotel = $stay?->stored_hotel ?? $stay?->hotel;
        if ($hotel === null && $hid !== null) {
            $hotel = DB::table('rt_supplier_hotels as sh')->join('rt_hotels as h', 'h.id', '=', 'sh.hotel_id')
                ->where('sh.supplier_id', $booking->supplier_id)->where('sh.external_hotel_id', (string) $hid)->value('h.name_en');
            $hotel ??= app(\App\Services\Hotels\RateHawkHotelContentService::class)->cached($hid, 'en')['name'] ?? null;
        }
        $snapshot = json_decode($request->royal_policy_snapshot ?? 'null', true);

        return [
            'reference' => $booking->booking_no, 'hotel' => $hotel,
            'check_in' => $stay?->check_in, 'check_out' => $stay?->check_out,
            'deadline' => $snapshot['free_cancellation_until'] ?? null,
            'status' => $request->status,
            'customer_cancellation_charge' => null, 'customer_refund_amount' => null,
        ];
    }

    private function deliver(int $id): void
    {
        $event = DB::table('rt_cancellation_events')->where('id', $id)->where('mail_state', 'pending');
        $queued = (clone $event)->first(['event', 'request_id']);
        if (!$queued) {
            return;
        }
        $allowed = in_array($queued->event, self::NOTICE_EVENTS, true)
            || isset(self::LEGACY_CUSTOMER_LABELS[$queued->event]);
        if (!$allowed || ($queued->event === 'terms_changed' && !DB::table('rt_cancellation_requests')
            ->where('id', $queued->request_id)->where('status', 'awaiting_acceptance')->exists())) {
            $event->update(['mail_state' => 'suppressed', 'updated_at' => now()]);
            return;
        }
        if ($event->update(['mail_state' => 'sending', 'updated_at' => now()]) !== 1) {
            return;
        }
        $attempted = false;
        $state = 'pending';
        try {
            $row = DB::table('rt_cancellation_events')->where('id', $id)->first();
            $details = json_decode($row->details, true, flags: JSON_THROW_ON_ERROR);
            $recipient = Crypt::decryptString($row->recipient_encrypted);
            [$subject, $body, $html] = in_array($row->event, ['admin_action_required', 'admin_action_reminder'], true)
                ? $this->internalMessage($row, $details)
                : $this->customerMessage($row, $details);
            $send = function ($message) use ($recipient, $subject, $html, &$attempted): void {
                $message->to($recipient)->subject($subject);
                if ($html) {
                    RoyalDocumentLogo::embed($message);
                }
                $attempted = true;
            };
            $result = $html ? Mail::html($body, $send) : Mail::raw($body, $send);
            $state = $result ? 'sent' : 'review';
        } catch (Throwable $error) {
            $state = $attempted ? 'review' : 'pending';
            Log::warning('Cancellation notification could not be completed.', ['event_id' => $id, 'error_type' => get_class($error)]);
        }
        DB::table('rt_cancellation_events')->where('id', $id)->where('mail_state', 'sending')
            ->update(['mail_state' => $state, 'updated_at' => now()]);
    }

    /**
     * Customer-safe cancellation type for a cancelled outcome, from the accepted Royal policy snapshot only.
     * Free cancellation is stated only when it was verified and the refund completed; anything unclear asks
     * the customer to contact Royal. The date is the Royal deadline as a date (never supplier data or ISO).
     *
     * @return array{0: string, 1: ?string}
     */
    public static function cancellationType(?array $snapshot, string $kind): array
    {
        if (($snapshot['verified'] ?? false) !== true) {
            return ['Contact Royal Vacation for details.', null];
        }
        $type = $snapshot['type'] ?? null;
        if ($type === 'free_cancellation' && $kind === 'cancelled_refunded') {
            try {
                $until = isset($snapshot['free_cancellation_until'])
                    ? CarbonImmutable::parse($snapshot['free_cancellation_until'])->utc()->format('j M Y') : null;
            } catch (Throwable) {
                $until = null;
            }

            return ['Cancelled free of charge', $until];
        }

        return match ($type) {
            'non_refundable' => ['Non-refundable, no refund', null],
            'partial_refund' => ['Cancellation charges applied', null],
            default => ['Contact Royal Vacation for details.', null],
        };
    }

    /** @return array{0: string, 1: string, 2: bool} */
    private function customerMessage(object $row, array $details): array
    {
        $fields = $details['mail'];
        // Customer-facing price only: the issued invoice total (final selling price).
        $request = DB::table('rt_cancellation_requests as c')->join('rt_bookings as b', 'b.id', '=', 'c.booking_id')
            ->where('c.id', $row->request_id)->first(['c.*', 'b.order_id', 'b.company_id', 'b.booking_no']);
        $invoice = DB::table('rt_invoices')->where('order_id', $request->order_id)->where('company_id', $request->company_id)
            ->where('invoice_no', 'INV-' . $request->booking_no)->where('status', 'issued')->whereNotNull('issued_at')
            ->first(['total', 'currency']);
        $fields['company_name'] = BookingCompanyName::resolve($request->booking_id)['company_name'];
        $fields['customer_total'] = $invoice ? bcadd((string) $invoice->total, '0', 2) : null;
        $fields['currency'] = $invoice ? trim($invoice->currency) : null;
        $fields['status'] = $request->status;
        $kind = $row->event === 'customer_outcome' ? ($details['outcome'] ?? null) : null;
        $fields['outcome'] = $kind;
        $fields['requires_acceptance'] = $row->event === 'terms_changed';
        // No end-customer refund or charge is recorded by the current workflow (same as the invoice).
        $fields['customer_refund_amount'] = null;
        $fields['customer_cancellation_charge'] = null;
        if (in_array($kind, ['cancelled_refunded', 'cancelled_no_refund', 'cancelled_refund_declined'], true)) {
            [$fields['cancellation_type'], $fields['free_until']] = self::cancellationType(
                json_decode($request->royal_policy_snapshot ?? 'null', true), $kind);
            $fields['deadline'] = null; // replaced by the readable free-cancellation date (never the raw ISO value)
        }
        $label = $kind !== null ? self::OUTCOMES[$kind]
            : ($row->event === 'terms_changed' ? 'Cancellation terms changed' : self::LEGACY_CUSTOMER_LABELS[$row->event]);
        $body = view('emails.cancellation-status', compact('fields', 'label'))->render();

        return ['Royal Vacation | ' . $label . ' | ' . $fields['reference'], $body, true];
    }

    /** @return array{0: string, 1: string, 2: bool} */
    private function internalMessage(object $row, array $details): array
    {
        $request = DB::table('rt_cancellation_requests as c')->join('rt_bookings as b', 'b.id', '=', 'c.booking_id')
            ->where('c.id', $row->request_id)->first(['c.status', 'c.refund_status', 'c.booking_id', 'b.booking_no']);
        $title = self::ADMIN_ACTIONS[$details['action'] ?? ''] ?? 'Cancellation needs Royal action';
        $prefix = $row->event === 'admin_action_reminder' ? 'Reminder: ' : '';
        $body = $prefix . $title . "\n"
            . "Booking: {$request->booking_no}\n"
            . 'Cancellation status: ' . $request->status . "\n"
            . 'Refund status: ' . ($request->refund_status ?? 'none') . "\n"
            . 'Review: ' . url('/admin/account-review/bookings/' . $request->booking_id) . "\n";

        return ['Royal internal | ' . $prefix . $title . ' | ' . $request->booking_no, $body, false];
    }
}
