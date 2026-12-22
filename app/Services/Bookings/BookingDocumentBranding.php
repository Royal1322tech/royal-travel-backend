<?php

namespace App\Services\Bookings;

final class BookingDocumentBranding
{
    public function resolve(?string $bookingId): array
    {
        $company = BookingCompanyName::resolve($bookingId);

        return [
            'company_name' => $company['company_name'],
            'company_legal_name' => $company['company_legal_name'],
            'logo_data_uri' => RoyalDocumentLogo::dataUri(),
        ];
    }
}
