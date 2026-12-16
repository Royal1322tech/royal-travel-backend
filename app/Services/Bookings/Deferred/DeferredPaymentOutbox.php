<?php

namespace App\Services\Bookings\Deferred;

use App\Support\DatabaseClock;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Durable mail for pay later bookings in rt_outbox_events: the single unpaid confirmation to the booking
 * contact and protected alerts to Royal Operations. Rows hold IDs and reasons only, never guest or price data.
 *
 * States: pending, sending, sent, suppressed, configuration_missing (no Operations mailbox; retried) and
 * review (transport outcome unknown; resent only after an operator verifies non-delivery).
 */
final class DeferredPaymentOutbox
{
    private const ALERT = 'booking.deferred_alert';

    public const ALERTS = [
        'confirmation_uncertain' => 'Payment deadline passed while the supplier confirmation is still uncertain',
        'supplier_terms_changed' => 'Confirmed supplier terms differ from the accepted pay later terms',
        'supplier_lookup_failed' => 'Unpaid cancellation cannot reach the supplier yet',
        'safety_window_missed' => 'Unpaid cancellation was not sent: free supplier cancellation is no longer verified',
        'supplier_unconfirmed' => 'Unpaid cancellation is not confirmed by the supplier',
        'supplier_refused' => 'Supplier refused the unpaid cancellation',
        'supplier_charge' => 'Unpaid booking cancelled without a verified zero supplier charge',
        'hotel_release_required' => 'Unpaid offline booking needs a verified hotel release',
        'hotel_release_unresolved' => 'Hotel release of an unpaid offline booking is unresolved',
        'reminder' => 'Unpaid cancellation is still under verification',
    ];

    public function __construct(private readonly DatabaseClock $clock) {}

    public static function operationsMailbox(): ?string
    {
        $mailbox = config('offline.operations_mailbox');

        return is_string($mailbox) && filter_var($mailbox, FILTER_VALIDATE_EMAIL) ? $mailbox : null;
    }

    public function confirmedUnpaid(string $bookingId): void
    {
        // After a resolved review the same never-sent event is reopened; a sent one stays the only confirmation.
        $key = 'confirmed-unpaid:'.$bookingId;
        $reopened = DB::table('rt_outbox_events')->where('event_key', $key)->where('state', 'suppressed')
            ->update(['state' => 'pending', 'processed_at' => null, 'next_attempt_at' => null]);
        if ($reopened === 0) {
            $this->insert($bookingId, DeferredPayments::CONFIRMED_MAIL, $key, []);
        } else {
            $this->deliverAfterCommit((string) DB::table('rt_outbox_events')->where('event_key', $key)->value('id'));
        }
    }

    /** At most one alert per booking and reason ($suffix separates daily reminders). */
    public function alert(string $bookingId, string $reason, string $suffix = ''): void
    {
        $this->insert($bookingId, self::ALERT, 'deferred-alert:'.$bookingId.':'.$reason.$suffix, ['reason' => $reason]);
        DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->update(['last_alert_at' => now()]);
    }

    public function suppress(string $bookingId, string $type): void
    {
        DB::table('rt_outbox_events')->where('aggregate_id', $bookingId)->where('event_type', $type)
            ->where('state', 'pending')->update(['state' => 'suppressed', 'processed_at' => now()]);
    }

    private function insert(string $bookingId, string $type, string $key, array $payload): void
    {
        $id = (string) Str::uuid();
        $inserted = DB::table('rt_outbox_events')->insertOrIgnore(['id' => $id, 'aggregate_type' => 'booking', 'aggregate_id' => $bookingId,
            'event_type' => $type, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'state' => 'pending',
            'event_key' => $key, 'created_at' => now()]);
        if ($inserted === 1) {
            $this->deliverAfterCommit($id);
        }
    }

    private function deliverAfterCommit(string $id): void
    {
        DB::afterCommit(function () use ($id): void {
            try {
                $this->deliver($id);
            } catch (Throwable $error) {
                Log::warning('Pay later notification deferred.', ['event_id' => $id, 'error_type' => get_class($error)]);
            }
        });
    }

    public function deliverPending(int $limit): void
    {
        $types = [DeferredPayments::CONFIRMED_MAIL, self::ALERT];
        DB::table('rt_outbox_events')->whereIn('event_type', $types)->where('state', 'sending')
            ->where('claimed_at', '<', now()->subMinutes(15))->update(['state' => 'review', 'last_error' => 'stale_claim']);
        DB::table('rt_outbox_events')->whereIn('event_type', $types)->whereIn('state', ['pending', 'configuration_missing'])
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('created_at')->limit($limit)->pluck('id')->each(fn ($id) => $this->deliver($id));
    }

    public function retryReviewed(string $id): bool
    {
        $reset = DB::table('rt_outbox_events')->where('id', $id)->whereIn('event_type', [DeferredPayments::CONFIRMED_MAIL, self::ALERT])
            ->where('state', 'review')->update(['state' => 'pending', 'next_attempt_at' => null]);
        if ($reset === 1) {
            $this->deliver($id);
        }

        return DB::table('rt_outbox_events')->where('id', $id)->value('state') === 'sent';
    }

    public function deliver(string $id): void
    {
        $event = $this->claim($id);
        if ($event === null) {
            return;
        }
        $attempted = false;
        try {
            [$recipient, $subject, $body, $html] = $event->event_type === self::ALERT
                ? $this->alertMessage($event) : $this->confirmedMessage($event);
            $send = function ($message) use ($recipient, $subject, &$attempted): void {
                $message->to($recipient)->subject($subject);
                $attempted = true;
            };
            $sent = $html ? Mail::html($body, $send) : Mail::raw($body, $send);
            $this->finish($id, $sent ? 'sent' : 'review', $sent ? null : 'transport_not_acknowledged');
        } catch (Throwable $error) {
            Log::warning('Pay later notification requires attention.', ['event_id' => $id, 'error_type' => get_class($error)]);
            // Once handed to the transport the message may have left: never resend it automatically.
            $this->finish($id, $attempted ? 'review' : 'pending', class_basename($error), (int) $event->attempts + 1);
        }
    }

    private function finish(string $id, string $state, ?string $error, int $attempt = 0): void
    {
        DB::table('rt_outbox_events')->where('id', $id)->where('state', 'sending')->update([
            'state' => $state, 'last_error' => $error === null ? null : substr($error, 0, 120),
            'processed_at' => $state === 'sent' ? now() : null,
            'next_attempt_at' => $state === 'pending' ? now()->addMinutes(min(30, 2 ** min($attempt, 5))) : null,
        ]);
    }

    /** Claims one event, re-reading booking and payment under the booking lock so a stale notice is never sent. */
    private function claim(string $id): ?object
    {
        return DB::transaction(function () use ($id): ?object {
            $bookingId = DB::table('rt_outbox_events')->where('id', $id)->value('aggregate_id');
            if ($bookingId === null) {
                return null;
            }
            $booking = DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->first();
            $row = DB::table('rt_booking_deferred_payments')->where('booking_id', $bookingId)->lockForUpdate()->first();
            $event = DB::table('rt_outbox_events')->where('id', $id)->lockForUpdate()->first();
            if ($booking === null || $row === null || ! in_array($event->state, ['pending', 'configuration_missing'], true)) {
                return null;
            }
            if ($event->event_type === self::ALERT) {
                if (self::operationsMailbox() === null) {
                    DB::table('rt_outbox_events')->where('id', $id)
                        ->update(['state' => 'configuration_missing', 'next_attempt_at' => now()->addMinutes(5)]);

                    return null;
                }
            } else {
                if ($row->state !== 'unpaid' || $row->review_reason !== null || $booking->status !== 'confirmed'
                    || $this->clock->now()->gte(DeferredPayments::time($row->deadline_at))) {
                    DB::table('rt_outbox_events')->where('id', $id)->update(['state' => 'suppressed', 'processed_at' => now()]);

                    return null;
                }
                // The supplier terms are checked read-only right after confirmation. Wait for it briefly, but a
                // lookup outage must not hide the accepted deadline from the customer.
                if ($booking->source !== 'offline' && $row->terms_checked_at === null
                    && DeferredPayments::time($booking->confirmed_at)->addMinutes(10)->gt($this->clock->now())) {
                    return null;
                }
            }
            DB::table('rt_outbox_events')->where('id', $id)
                ->update(['state' => 'sending', 'claimed_at' => now(), 'attempts' => $event->attempts + 1]);
            $event->booking = $booking;
            $event->deferred = $row;

            return $event;
        });
    }

    /** @return array{0: string, 1: string, 2: string, 3: bool} */
    private function confirmedMessage(object $event): array
    {
        $booking = $event->booking;
        $recipient = Crypt::decryptString((string) DB::table('rt_booking_supplier_contacts')->where('booking_id', $booking->id)->value('email_encrypted'));
        $stay = DB::table('rt_hotel_booking_details as d')->leftJoin('rt_hotels as h', 'h.id', '=', 'd.hotel_id')
            ->where('d.booking_id', $booking->id)->first(['d.hotel_name', 'h.name_en', 'd.check_in', 'd.check_out', 'd.rooms_count']);
        $body = view('emails.booking-confirmed-unpaid', [
            'reference' => $booking->booking_no,
            'hotel' => $stay?->hotel_name ?? $stay?->name_en,
            'checkIn' => $stay?->check_in, 'checkOut' => $stay?->check_out, 'rooms' => $stay?->rooms_count,
            'amount' => trim($event->deferred->currency).' '.bcdiv((string) $event->deferred->amount_minor, '100', 2),
            'deadline' => DeferredPayments::time($event->deferred->deadline_at)->format('j M Y, H:i').' UTC',
        ])->render();

        return [$recipient, 'Royal Travel booking confirmed, payment due - '.$booking->booking_no, $body, true];
    }

    /** @return array{0: string, 1: string, 2: string, 3: bool} */
    private function alertMessage(object $event): array
    {
        $title = self::ALERTS[json_decode($event->payload, true)['reason'] ?? ''] ?? 'Pay later booking needs Royal action';
        $booking = $event->booking;
        $path = $booking->source === 'offline' ? '/admin/offline-bookings/' : '/admin/account-review/bookings/';
        $body = $title."\nBooking: {$booking->booking_no}\nBooking status: {$booking->status}\n"
            .'Royal payment deadline: '.DeferredPayments::iso(DeferredPayments::time($event->deferred->deadline_at))."\n"
            ."The customer has not paid and will not be charged automatically.\nReview: ".url($path.$booking->id)."\n";

        return [self::operationsMailbox(), 'Royal Operations | '.$title.' | '.$booking->booking_no, $body, false];
    }
}
