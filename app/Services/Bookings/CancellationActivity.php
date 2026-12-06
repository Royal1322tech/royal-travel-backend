<?php

namespace App\Services\Bookings;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class CancellationActivity
{
    private const MAIL_LABELS = [
        'request_submitted' => 'Cancellation request submitted',
        'pending_admin' => 'Cancellation pending Royal review',
        'pending_supplier' => 'Cancellation pending confirmation',
        'cancellation_approved' => 'Cancellation approved',
        'cancellation_rejected' => 'Cancellation rejected',
        'terms_changed' => 'Cancellation terms changed',
        'cancelled' => 'Booking cancellation confirmed',
        'non_refundable' => 'Non-refundable cancellation',
        'partial_refund_approved' => 'Partial agency wallet refund approved',
        'full_refund_approved' => 'Full agency wallet refund approved',
        'refund_rejected' => 'Agency wallet refund rejected',
        'refund_processing' => 'Agency wallet refund processing',
        'refund_completed' => 'Agency wallet refund completed',
        'refund_failed' => 'Agency wallet refund failed',
    ];

    /** Record audit and mail outbox together with the locked request's state change. */
    public function record(string $id, string $event, ?int $actor = null, ?string $reason = null, array $details = []): void
    {
        $recipient = null;
        if (isset(self::MAIL_LABELS[$event]) && !DB::table('rt_cancellation_events')->where('request_id', $id)
            ->where('event', $event)->whereNotNull('mail_state')->exists()) {
            $request = DB::table('rt_cancellation_requests')->where('id', $id)->first();
            $recipient = DB::table('rt_booking_supplier_contacts')->where('booking_id', $request->booking_id)->value('email_encrypted');
            $booking = DB::table('rt_bookings')->where('id', $request->booking_id)->first();
            $stay = DB::table('rt_hotel_booking_details as d')->leftJoin('rt_hotels as h', 'h.id', '=', 'd.hotel_id')
                ->where('d.booking_id', $booking->id)->first(['h.name_en as hotel', 'd.check_in', 'd.check_out']);
            $hid = DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $booking->id)->value('hid');
            $hotel = $stay?->hotel;
            if ($hotel === null && $hid !== null) {
                $hotel = DB::table('rt_supplier_hotels as sh')->join('rt_hotels as h', 'h.id', '=', 'sh.hotel_id')
                    ->where('sh.supplier_id', $booking->supplier_id)->where('sh.external_hotel_id', (string) $hid)->value('h.name_en');
                $hotel ??= app(\App\Services\Hotels\RateHawkHotelContentService::class)->cached($hid, 'en')['name'] ?? null;
            }
            $snapshot = json_decode($request->royal_policy_snapshot ?? 'null', true);
            $details['mail'] = [
                'reference' => $booking->booking_no, 'hotel' => $hotel,
                'check_in' => $stay?->check_in, 'check_out' => $stay?->check_out,
                'deadline' => $snapshot['free_cancellation_until'] ?? null,
                'status' => $request->status, 'refund_status' => $request->refund_status,
                'paid' => $request->paid_cents, 'charge' => $snapshot['estimated_cancellation_charge_cents'] ?? null,
                'approved' => $request->approved_refund_cents, 'settled' => $request->settled_refund_cents,
                'currency' => trim($request->currency ?? ''),
            ];
        }
        DB::table('rt_cancellation_events')->insert([
            'request_id' => $id, 'event' => $event,
            'actor_id' => $actor, 'reason' => $reason, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'recipient_encrypted' => $recipient,
            'mail_state' => isset($details['mail']) ? ($recipient ? 'pending' : 'review') : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function deliverPending(int $limit): void
    {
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
            ->update(['mail_state' => 'pending', 'updated_at' => now()]);
        if ($claimed !== 1) {
            return false;
        }
        $this->deliver($id);

        return $event->value('mail_state') === 'sent';
    }

    private function deliver(int $id): void
    {
        $claim = DB::table('rt_cancellation_events')->where('id', $id)->where('mail_state', 'pending');
        if ($claim->update(['mail_state' => 'sending', 'updated_at' => now()]) !== 1) {
            return;
        }
        $attempted = false;
        $state = 'pending';
        try {
            $row = DB::table('rt_cancellation_events')->where('id', $id)->first();
            $fields = json_decode($row->details, true, flags: JSON_THROW_ON_ERROR)['mail'];
            $recipient = Crypt::decryptString($row->recipient_encrypted);
            $label = self::MAIL_LABELS[$row->event];
            $body = view('emails.cancellation-status', compact('fields', 'label'))->render();
            $result = Mail::html($body, function ($message) use ($recipient, $label, $fields, &$attempted): void {
                $message->to($recipient)->subject('Royal Vacation | ' . $label . ' | ' . $fields['reference']);
                $attempted = true;
            });
            $state = $result ? 'sent' : 'review';
        } catch (Throwable $error) {
            $state = $attempted ? 'review' : 'pending';
            Log::warning('Cancellation notification could not be completed.', ['event_id' => $id, 'error_type' => get_class($error)]);
        }
        DB::table('rt_cancellation_events')->where('id', $id)->where('mail_state', 'sending')
            ->update(['mail_state' => $state, 'updated_at' => now()]);
    }
}
