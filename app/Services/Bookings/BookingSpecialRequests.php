<?php

namespace App\Services\Bookings;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

final class BookingSpecialRequests
{
    public const DISCLAIMER_EN = 'Special requests are subject to availability and hotel confirmation.';
    public const DISCLAIMER_AR = 'الطلبات الخاصة تخضع للتوافر وتأكيد الفندق.';

    public function read(string $bookingId): ?array
    {
        $row = $this->query($bookingId)->first();
        if (!$row) {
            return null;
        }
        return [
            'text' => $row->request_text, 'delivery_status' => $row->status,
            'supplier_accepted_at' => $row->supplier_accepted_at,
            'hotel_confirmed' => false,
            'follow_up' => $row->operations_ticket_id ? [
                'ticket_id' => $row->operations_ticket_id,
                'status' => DB::table('rt_support_tickets')->where('id', $row->operations_ticket_id)->value('status'),
            ] : null,
            'disclaimer_en' => self::DISCLAIMER_EN, 'disclaimer_ar' => self::DISCLAIMER_AR,
        ];
    }

    public function text(string $bookingId): ?string
    {
        return $this->query($bookingId)->value('request_text');
    }

    public function submitted(string $bookingId): void
    {
        $this->query($bookingId)->where('status', 'saved')->update(['status' => 'submitted', 'submitted_at' => now()]);
    }

    public function accepted(string $bookingId): void
    {
        $this->query($bookingId)->whereIn('status', ['submitted', 'delivery_unknown'])
            ->update(['status' => 'supplier_accepted', 'supplier_accepted_at' => now()]);
    }

    private function query(string $bookingId)
    {
        return DB::table('rt_special_requests')->where('booking_id', $bookingId)->where('delivery_version', 1);
    }

    /** Never replay Finish to recover a comment. A linked support ticket is the recovery path. */
    public function followUp(string $bookingId, string $status = 'delivery_unknown'): void
    {
        DB::transaction(function () use ($bookingId, $status): void {
            $row = $this->query($bookingId)->lockForUpdate()->first();
            if (!$row || $row->operations_ticket_id || $row->status === 'supplier_accepted') {
                return;
            }
            $booking = DB::table('rt_bookings as b')->join('rt_orders as o', 'o.id', '=', 'b.order_id')
                ->where('b.id', $bookingId)->first(['b.company_id', 'b.booking_no', 'o.created_by']);
            $ticket = (string) Str::uuid();
            DB::table('rt_support_tickets')->insert([
                'id' => $ticket, 'ticket_no' => 'SR-' . $row->id, 'booking_id' => $bookingId,
                'company_id' => $booking->company_id, 'created_by' => $booking->created_by,
                'category' => 'booking_issue', 'subject' => 'Special request delivery requires Operations follow-up',
                'status' => 'open', 'request_key' => 'special-request-' . $row->id,
                'request_hash' => hash('sha256', $row->id), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('rt_support_ticket_messages')->insert([
                'id' => (string) Str::uuid(), 'ticket_id' => $ticket, 'actor_user_id' => $booking->created_by,
                'actor_type' => 'employee', 'body' => $row->request_text . "\n" . self::DISCLAIMER_EN,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->query($bookingId)->update([
                'status' => $status, 'operations_ticket_id' => $ticket,
                'notification_state' => 'pending', 'notification_updated_at' => now(),
            ]);
        });
    }

    /** New managed requests only. No historical text is submitted or mailed. */
    public function recoverAndNotify(): void
    {
        $ids = DB::table('rt_special_requests as s')
            ->join('rt_supplier_booking_attempts as a', 'a.booking_id', '=', 's.booking_id')
            ->where('s.delivery_version', 1)->where('s.status', 'submitted')
            ->where('s.submitted_at', '<', now()->subMinutes(2))
            ->whereIn('a.state', ['finish_unknown', 'processing', 'confirmed'])
            ->limit(50)->pluck('s.booking_id');
        foreach ($ids as $id) {
            $this->followUp($id);
        }
        DB::table('rt_special_requests')->where('delivery_version', 1)->where('notification_state', 'sending')
            ->where('notification_updated_at', '<', now()->subMinutes(15))
            ->update(['notification_state' => 'review', 'notification_updated_at' => now()]);
        $rows = DB::table('rt_special_requests')->where('delivery_version', 1)
            ->where('notification_state', 'pending')->limit(50)->get();
        foreach ($rows as $row) {
            $this->notify($row);
        }
    }

    public function retryReviewed(string $id): bool
    {
        $row = DB::table('rt_special_requests')->where('id', $id)->where('delivery_version', 1);
        if ((clone $row)->where('notification_state', 'review')
            ->update(['notification_state' => 'pending', 'notification_updated_at' => now()]) !== 1) {
            return false;
        }
        $this->notify($row->firstOrFail());
        return $row->value('notification_state') === 'sent';
    }

    private function notify(object $row): void
    {
        $claim = $this->query($row->booking_id)->where('notification_state', 'pending');
        if ($claim->update(['notification_state' => 'sending', 'notification_updated_at' => now()]) !== 1) {
            return;
        }
        $attempted = false;
        $state = 'pending';
        try {
            $inbox = (string) config('booking_mail.royal_inbox');
            if (!filter_var($inbox, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Royal Operations mailbox unavailable.');
            }
            $link = url('/admin/support-tickets/' . $row->operations_ticket_id);
            $result = Mail::raw('A booking special request needs Operations follow-up. Review the protected ticket: ' . $link,
                function ($message) use ($inbox, &$attempted): void {
                    $message->to($inbox)->subject('Royal internal | Special request follow-up');
                    $attempted = true;
                });
            $state = $result ? 'sent' : 'review';
        } catch (Throwable $error) {
            $state = $attempted ? 'review' : 'pending';
            Log::warning('Special request notification deferred.', ['request_id' => $row->id, 'error_type' => get_class($error)]);
        }
        $this->query($row->booking_id)->where('notification_state', 'sending')
            ->update(['notification_state' => $state, 'notification_updated_at' => now()]);
    }
}
