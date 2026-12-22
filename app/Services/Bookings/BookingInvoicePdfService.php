<?php

namespace App\Services\Bookings;

use Dompdf\Dompdf;
use Dompdf\Options;

final class BookingInvoicePdfService
{
    public function render(array $data): string
    {
        return $this->renderDocument('invoices.booking', $data);
    }

    public function renderDocument(string $view, array $data): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);

        if ($view === 'invoices.voucher') {
            $company = BookingCompanyName::resolve($data['booking_id'] ?? null);
            if ($company['company_id'] !== null) {
                $data['company_name'] = $company['company_name'];
            }
            return $this->output($view, $data, [], $options);
        }

        $branding = app(BookingDocumentBranding::class)->resolve($data['booking_id'] ?? null);

        if ($branding['company_legal_name'] !== null) {
            $data['company_name'] = $branding['company_name'];
            $data['company_legal_name'] = $branding['company_legal_name'];
        }

        try {
            return $this->output($view, $data, $branding, $options);
        } catch (\Throwable $error) {
            if ($branding['logo_data_uri'] === null) {
                throw $error;
            }
            $branding['logo_data_uri'] = null;
            return $this->output($view, $data, $branding, $options);
        }
    }

    private function output(string $view, array $data, array $branding, Options $options): string
    {
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view($view, ['invoice' => $data, 'branding' => $branding])->render(), 'UTF-8');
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
