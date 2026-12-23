<?php

namespace App\Services\Offline;

use App\Modules\Bookings\Models\Booking;
use App\Services\Bookings\B2BConfirmationInvoice;
use App\Services\Bookings\BookingCompanyName;
use App\Services\Bookings\RoyalDocumentLogo;
use App\Services\Bookings\Deferred\DeferredPayments;
use App\Services\Notifications\B2BNotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class OfflineDelivery
{
    public function deliver(string $id): void
    {
        $event = DB::transaction(function () use ($id) {
            $row = DB::table('rt_offline_events')->where('id', $id)->lockForUpdate()->first();
            if (! $row || $row->delivered_at || $row->delivery_state === 'review'
                || ($row->retry_at && now()->lt($row->retry_at))) {
                return null;
            }
            if ($row->delivery_state === 'sending') {
                if (now()->gt(Carbon::parse($row->retry_at ?? $row->created_at)->addMinutes(15))) {
                    DB::table('rt_offline_events')->where('id', $id)->update(['delivery_state' => 'review']);
                }

                return null;
            }
            DB::table('rt_offline_events')->where('id', $id)->update(['delivery_state' => 'sending', 'retry_at' => now()]);

            return $row;
        });
        if (! $event) {
            return;
        }
        $transport = false;
        try {
            $booking = Booking::findOrFail($event->booking_id);
            $state = app(OfflineBooking::class)->status($booking->id);
            // Hotel release alerts go to Operations through the pay later outbox.
            if (in_array($event->action, ['internal_note', 'restocked', 'hotel_release_unresolved'], true)) {
                $this->done($id);

                return;
            }
            $creator = DB::table('rt_orders')->where('id', $booking->order_id)->value('created_by');
            app(B2BNotificationService::class)->sendToUser($booking->company_id, (int) $creator, 'offline.'.$event->action,
                'Booking update', 'تحديث الحجز', 'Open your booking for its current status.', 'افتح الحجز لمعرفة حالته.',
                ['booking_id' => $booking->id, 'booking_no' => $booking->booking_no], null, 'offline:'.$id);
            if ($event->action === 'confirm' && ! DeferredPayments::exists($booking->id)) {
                DB::transaction(function () use ($booking) {
                    DB::table('rt_bookings')->where('id', $booking->id)->lockForUpdate()->first();
                    app(B2BConfirmationInvoice::class)->record($booking);
                });
                app(B2BConfirmationInvoice::class)->deliver($booking->id);
            }
            $internal = ($event->action === 'submitted' && $state['status'] === 'pending')
                || ($event->action === 'cancellation_requested' && $state['cancellation_status'] === 'pending_admin_approval')
                || ($event->action === 'refund_failed' && $state['refund_status'] === 'failed');
            $customer = in_array($event->action, ['cancelled_pending', 'cancellation_rejected', 'refund_completed', 'payment_expired', 'hotel_released'], true)
                || ($event->action === 'cancellation_approved' && $state['refund_status'] === 'completed');
            if ($internal || $customer) {
                if ($internal) {
                    $recipient = config('offline.operations_mailbox');
                    if (! is_string($recipient) || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                        DB::table('rt_offline_events')->where('id', $id)->update(['delivery_state' => 'configuration_missing', 'retry_at' => now()->addMinutes(5)]);

                        return;
                    }
                    $body = 'Royal Operations action required for '.$booking->booking_no.'. Open the protected Admin booking: '.url('/admin/offline-bookings/'.$booking->id);
                    Mail::raw($body, function ($m) use ($recipient, $booking, &$transport) {
                        $m->to($recipient)->subject('Royal Operations | '.$booking->booking_no);
                        $transport = true;
                    });
                } else {
                    $contact = DB::table('rt_booking_supplier_contacts')->where('booking_id', $booking->id)->firstOrFail();
                    $recipient = Crypt::decryptString($contact->email_encrypted);
                    $s = json_decode(DB::table('rt_offline_bookings')->where('booking_id', $booking->id)->value('snapshot'), true);
                    $label = 'Booking cancellation update';
                    $closed = DB::table('rt_booking_deferred_payments')->where('booking_id', $booking->id)->where('state', '<>', 'paid')->value('closed_reason');
                    $fields = ['reference' => $booking->booking_no, 'hotel' => $s['hotel_name'], 'check_in' => $s['checkin'], 'check_out' => $s['checkout'],
                        'free_until' => $s['royal_deadline'], 'status' => $state['cancellation_status'], 'customer_total' => bcdiv((string) $s['total_cents'], '100', 2),
                        'currency' => 'USD', 'outcome' => $event->action === 'cancellation_rejected' ? 'rejected' : 'cancelled_refunded'];
                    $fields['company_name'] = BookingCompanyName::resolve($booking->id)['company_name'];
                    if ($closed !== null) {
                        $fields = array_replace($fields, ['customer_total' => null,
                            'outcome' => $closed === 'payment_deadline' ? 'cancelled_payment_deadline' : 'cancelled_unpaid']);
                    }
                    $body = view('emails.cancellation-status', compact('fields', 'label'))->render();
                    Mail::html($body, function ($m) use ($recipient, $booking, &$transport) {
                        $m->to($recipient)->subject('Royal Vacation | Cancellation outcome | '.$booking->booking_no);
                        RoyalDocumentLogo::embed($m);
                        $transport = true;
                    });
                }
            }
            $this->done($id);
        } catch (\Throwable) {
            DB::table('rt_offline_events')->where('id', $id)->update([
                'delivery_state' => $transport ? 'review' : 'pending', 'retry_at' => now()->addMinutes(5)]);
        }
    }

    private function done(string $id): void
    {
        DB::table('rt_offline_events')->where('id', $id)->update(['delivered_at' => now(), 'delivery_state' => 'delivered', 'retry_at' => null]);
    }

    public function pending(): void
    {
        DB::table('rt_offline_events')->whereNull('delivered_at')->where('delivery_state', '!=', 'review')
            ->where(fn ($q) => $q->whereNull('retry_at')->orWhere('retry_at', '<=', now()))
            ->orderBy('created_at')->limit(100)->pluck('id')->each(fn ($id) => $this->deliver($id));
        DB::table('rt_offline_bookings')->where('refund', 'approved')->limit(50)->pluck('booking_id')
            ->each(fn ($id) => app(OfflineBooking::class)->settle($id));
    }
}
