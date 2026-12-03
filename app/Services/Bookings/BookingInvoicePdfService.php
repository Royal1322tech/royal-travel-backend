<?php

namespace App\Services\Bookings;

use Dompdf\Dompdf;
use Dompdf\Options;

final class BookingInvoicePdfService
{
    public function render(array $data): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('invoices.booking', ['invoice' => $data])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    public function download(array $data)
    {
        $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', $data['invoice_no']) . '.pdf';

        return response($this->render($data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
