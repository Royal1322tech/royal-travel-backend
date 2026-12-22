<?php

namespace App\Services\Bookings;

use Illuminate\Support\Facades\DB;

final class BookingCompanyName
{
    /** Resolve branding from the booking's current company, independently of the requesting user. */
    public static function resolve(?string $bookingId): array
    {
        $company = DB::table('rt_bookings as b')->join('rt_companies as c', 'c.id', '=', 'b.company_id')
            ->where('b.id', $bookingId)->first(['c.id', 'c.display_name', 'c.legal_name']);
        $displayName = trim($company?->display_name ?? '');

        return [
            'company_id' => $company?->id,
            'company_name' => $displayName !== '' ? $displayName : $company?->legal_name,
            'company_legal_name' => $company?->legal_name,
        ];
    }
}
