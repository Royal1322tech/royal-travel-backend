<?php

namespace App\Services\Bookings;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class RoyalInternalBookingMail
{
    public function send(string $bookingId): void
    {
        $claimed = false;

        try {
            $booking = DB::table('rt_bookings')
                ->where('id', $bookingId)
                ->where('status', 'confirmed')
                ->first(['booking_no', 'approved_total', 'currency', 'selling_price_wallet']);

            if ($booking?->approved_total === null) {
                return;
            }

            $claimed = DB::table('rt_b2b_royal_internal_mail_deliveries')
                ->insertOrIgnore([
                    'booking_id' => $bookingId,
                    'state' => 'sending',
                ]) === 1;

            if (!$claimed) {
                return;
            }

            $inbox = (string) config('booking_mail.royal_inbox');
            if (!filter_var($inbox, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Invalid Royal internal mailbox.');
            }
            $amount = bcadd((string) $booking->approved_total, '0', 2);
            if ($booking->selling_price_wallet) {
                $snapshot = DB::table('rt_booking_price_snapshots')->where('booking_id', $bookingId)
                    ->whereNotNull('approved_at')->orderBy('version')->first(['supplier_cost', 'admin_markup']);
                if ($snapshot?->supplier_cost === null || $snapshot->admin_markup === null) {
                    throw new \RuntimeException('Missing approved purchase price.');
                }
                $amount = bcadd($snapshot->supplier_cost, $snapshot->admin_markup, 2);
            }
            $body = "Booking: {$booking->booking_no}\n"
                . "Agency purchase price including Royal markup: {$booking->currency} {$amount}\n";

            $sent = Mail::raw($body, function ($message) use ($inbox, $booking) {
                $message->to($inbox)
                    ->subject('Royal internal booking statement - ' . $booking->booking_no);
            });

            if ($sent === null) {
                throw new \RuntimeException('Mail transport did not acknowledge the message.');
            }

            DB::table('rt_b2b_royal_internal_mail_deliveries')
                ->where('booking_id', $bookingId)
                ->update(['state' => 'sent', 'updated_at' => now()]);
        } catch (\Throwable $error) {
            Log::warning('Royal internal booking email requires review.', [
                'booking_id' => $bookingId,
                'error_type' => get_class($error),
            ]);

            if ($claimed) {
                try {
                    DB::table('rt_b2b_royal_internal_mail_deliveries')
                        ->where('booking_id', $bookingId)
                        ->update(['state' => 'review', 'updated_at' => now()]);
                } catch (\Throwable $stateError) {
                    Log::warning('Royal internal booking email state could not be saved.', [
                        'booking_id' => $bookingId,
                        'error_type' => get_class($stateError),
                    ]);
                }
            }
        }
    }
}
