<?php

namespace App\Services\Bookings;

use App\Modules\Bookings\Models\Booking;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class B2BConfirmationInvoice
{
    public function record(Booking $booking): void
    {
        $price = DB::table('rt_booking_price_snapshots')
            ->where('booking_id', $booking->id)
            ->orderByDesc('version')
            ->first();

        $contact = DB::table('rt_booking_supplier_contacts')
            ->where('booking_id', $booking->id)
            ->first();

        if ($price?->customer_total === null || $contact === null
            || trim($price->currency) !== trim($booking->currency)) {
            throw new \RuntimeException('Missing B2B invoice price or contact.');
        }

        $invoiceId = (string) \Illuminate\Support\Str::uuid();
        $invoiceNumber = 'INV-' . $booking->booking_no;
        $currency = trim($price->currency);
        $total = (string) $price->customer_total;

        DB::table('rt_invoices')->insert([
            'id' => $invoiceId,
            'company_id' => $booking->company_id,
            'order_id' => $booking->order_id,
            'invoice_no' => $invoiceNumber,
            'currency' => $currency,
            'total' => $total,
            'status' => 'issued',
            'issued_at' => now(),
        ]);

        DB::table('rt_invoice_lines')->insert([
            'invoice_id' => $invoiceId,
            'booking_id' => $booking->id,
            'description' => 'Hotel booking ' . $booking->booking_no,
            'amount' => $total,
            'currency' => $currency,
        ]);

        DB::table('rt_b2b_invoice_mail_deliveries')->insert([
            'booking_id' => $booking->id,
            'invoice_id' => $invoiceId,
            'recipient_encrypted' => $contact->email_encrypted,
            'state' => 'pending',
        ]);
    }

    public function deliver(string $bookingId): void
    {
        try {
            $claimed = DB::table('rt_b2b_invoice_mail_deliveries')
                ->where('booking_id', $bookingId)
                ->where('state', 'pending')
                ->update(['state' => 'sending', 'updated_at' => now()]);

            if ($claimed !== 1) {
                return;
            }

            $delivery = DB::table('rt_b2b_invoice_mail_deliveries as d')
                ->join('rt_invoices as i', 'i.id', '=', 'd.invoice_id')
                ->join('rt_bookings as b', 'b.id', '=', 'd.booking_id')
                ->where('d.booking_id', $bookingId)
                ->select(
                    'd.recipient_encrypted', 'i.invoice_no', 'i.total',
                    'i.currency', 'i.issued_at', 'b.booking_no'
                )->first();

            $recipient = Crypt::decryptString($delivery->recipient_encrypted);
            $amount = e(trim($delivery->currency) . ' ' . bcadd((string) $delivery->total, '0', 2));
            $invoice = e($delivery->invoice_no);
            $booking = e($delivery->booking_no);
            $date = e(\Illuminate\Support\Carbon::parse($delivery->issued_at)->toDateString());
            $body = <<<HTML
            <h1>Royal Travel · Booking confirmed</h1>
            <p>Your hotel booking <strong>{$booking}</strong> is confirmed.</p>
            <h2>Invoice {$invoice}</h2>
            <p>Issue date: {$date}</p>
            <table>
                <tr><th>Description</th><th>Amount</th></tr>
                <tr><td>Hotel booking {$booking}</td><td>{$amount}</td></tr>
                <tr><th>Invoice total</th><th>{$amount}</th></tr>
            </table>
            HTML;

            $sent = Mail::html($body, function ($message) use ($recipient, $delivery) {
                $message->to($recipient)
                    ->subject('Royal Travel booking confirmed - ' . $delivery->booking_no);
            });

            if ($sent === null) {
                throw new \RuntimeException('Mail transport did not return a sent message.');
            }

            DB::table('rt_b2b_invoice_mail_deliveries')
                ->where('booking_id', $bookingId)
                ->update(['state' => 'sent', 'updated_at' => now()]);
        } catch (\Throwable $error) {
            Log::warning('B2B invoice delivery requires review.', [
                'booking_id' => $bookingId,
                'error_type' => get_class($error),
            ]);

            if (($claimed ?? 0) === 1) {
                try {
                    DB::table('rt_b2b_invoice_mail_deliveries')
                        ->where('booking_id', $bookingId)
                        ->where('state', 'sending')
                        ->update(['state' => 'review', 'updated_at' => now()]);
                } catch (\Throwable $stateError) {
                    Log::warning('B2B invoice delivery state could not be updated.', [
                        'booking_id' => $bookingId,
                        'error_type' => get_class($stateError),
                    ]);
                }
            }
        }
    }
}
