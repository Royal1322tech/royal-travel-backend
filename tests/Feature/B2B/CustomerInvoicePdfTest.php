<?php

namespace Tests\Feature\B2B;

use App\Services\Bookings\BookingInvoicePdfService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CustomerInvoicePdfTest extends TestCase
{
    public static function customerAmounts(): array
    {
        return [
            'unrecorded amounts' => [null, null],
            'explicit zeros' => ['0.00', '0.00'],
            'explicit positive amounts' => ['10.15', '24.85'],
        ];
    }

    #[DataProvider('customerAmounts')]
    public function test_customer_pdf_only_renders_explicit_customer_amounts(?string $charge, ?string $refund): void
    {
        $invoice = [
            'invoice_no' => 'INV-PRIVACY-TEST',
            'issued_at' => '2026-12-06',
            'booking_status' => 'cancelled',
            'currency' => 'USD',
            'total' => '55.00',
            'items' => [['description' => 'Hotel booking', 'amount' => '55.00']],
            'cancellation' => [
                'customer_cancellation_charge' => $charge,
                'customer_refund_amount' => $refund,
                'agency_wallet_refund_status' => 'full_approved',
                'agency_wallet_refund_cents' => 4620,
            ],
        ];

        $html = view('invoices.booking', ['invoice' => $invoice])->render();
        $this->assertStringContainsString('USD 55.00', $html);
        foreach (['agency wallet', 'full approved', '46.20'] as $internal) {
            $this->assertStringNotContainsString($internal, strtolower($html));
        }

        foreach (['Customer cancellation charge' => $charge, 'Customer refund' => $refund] as $label => $amount) {
            if ($amount === null) {
                $this->assertStringNotContainsString($label, $html);
            } else {
                $this->assertStringContainsString("$label: USD $amount", $html);
            }
        }

        $pdf = app(BookingInvoicePdfService::class)->render($invoice);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString(file_get_contents(resource_path('images/branding/royal-vacation-logo.jpeg')), $pdf);
    }
}
