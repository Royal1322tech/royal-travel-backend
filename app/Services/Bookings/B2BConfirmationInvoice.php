<?php

namespace App\Services\Bookings;

use App\Modules\Bookings\Models\Booking;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class B2BConfirmationInvoice
{
    public function __construct(
        private readonly BookingInvoiceReadService $invoices,
        private readonly BookingInvoicePdfService $pdf,
    ) {}

    public function record(Booking $booking): void
    {
        if ($booking->status !== 'confirmed' || Deferred\DeferredPayments::unpaid($booking->id) || DB::table('rt_b2b_invoice_mail_deliveries')
            ->where('booking_id', $booking->id)->exists()) {
            return;
        }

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
        $transportStarted = false;
        try {
            $claimed = Deferred\DeferredPayments::excludeUnpaid(DB::table('rt_b2b_invoice_mail_deliveries'), 'rt_b2b_invoice_mail_deliveries.booking_id')
                ->where('booking_id', $bookingId)
                ->where('state', 'pending')
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('rt_bookings as b')
                    ->whereColumn('b.id', 'rt_b2b_invoice_mail_deliveries.booking_id')
                    ->where('b.status', 'confirmed'))
                ->update(['state' => 'sending', 'updated_at' => now()]);

            if ($claimed !== 1) {
                return;
            }

            $delivery = DB::table('rt_b2b_invoice_mail_deliveries')->where('booking_id', $bookingId)->first();
            $confirmed = Booking::query()->whereKey($bookingId)->where('status', 'confirmed')->first();
            if ($confirmed === null) {
                throw new \RuntimeException('Booking is no longer confirmed.');
            }

            $data = $this->invoices->read($confirmed);
            if ($data['invoice_id'] !== $delivery->invoice_id) {
                throw new \RuntimeException('Invoice delivery does not match the issued invoice.');
            }
            $pdf = $this->pdf->render($data);
            $filename = 'Invoice-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $data['invoice_no']) . '.pdf';
            $voucherData = app(BookingVoucherService::class)->read($confirmed);
            $voucherPdf = $this->pdf->renderDocument('invoices.voucher', $voucherData);
            $voucherFilename = 'Voucher-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $data['booking_no']) . '.pdf';
            $recipient = Crypt::decryptString($delivery->recipient_encrypted);
            $amount = e($data['currency'] . ' ' . $data['total']);
            $invoice = e($data['invoice_no']);
            $booking = e($data['booking_no']);
            $date = e(\Illuminate\Support\Carbon::parse($data['issued_at'])->toDateString());
            // Same computed value as the attached voucher PDF, so the two cannot disagree.
            $cancellation = e($voucherData['cancellation']['message'] ?? 'Contact Royal Vacation to verify cancellation terms.');
            $logoCid = RoyalDocumentLogo::CID;
            $body = <<<HTML
            <img src="cid:{$logoCid}" width="132" height="88" alt="Royal Vacation">
            <h1>Royal Travel · Booking confirmed</h1>
            <p>Your hotel booking <strong>{$booking}</strong> is confirmed.</p>
            <p>Cancellation: {$cancellation}</p>
            <h2>Invoice {$invoice}</h2>
            <p>Issue date: {$date}</p>
            <table>
                <tr><th>Description</th><th>Amount</th></tr>
                <tr><td>Hotel booking {$booking}</td><td>{$amount}</td></tr>
                <tr><th>Invoice total</th><th>{$amount}</th></tr>
            </table>
            HTML;

            $sent = Mail::html($body, function ($message) use ($recipient, $data, $pdf, $filename, $voucherPdf, $voucherFilename, &$transportStarted) {
                $message->to($recipient)
                    ->subject('Royal Travel booking confirmed - ' . $data['booking_no'])
                    ->attachData($pdf, $filename, ['mime' => 'application/pdf'])
                    ->attachData($voucherPdf, $voucherFilename, ['mime' => 'application/pdf']);
                RoyalDocumentLogo::embed($message);
                $transportStarted = true;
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
                        // A provider may have accepted the message even if SMTP fails locally.
                        ->update(['state' => $transportStarted ? 'review' : 'pending', 'updated_at' => now()]);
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
