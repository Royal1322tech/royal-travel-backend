<?php

namespace App\Services\Bookings;

use App\Services\Hotels\RateHawkHotelContentService;
use Illuminate\Support\Facades\DB;

final class BookingVoucherService
{
    public function read(object $booking): array
    {
        abort_unless(in_array($booking->status, ['confirmed', 'completed'], true), 404, 'Voucher unavailable.');
        $data = app(BookingInvoiceReadService::class)->read($booking);
        $hid = DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $booking->id)->value('hid');
        $content = $hid ? app(RateHawkHotelContentService::class)->cached($hid, 'en') : null;
        $reference = DB::table('rt_supplier_booking_attempts as a')
            ->join('rt_supplier_external_refs as r', 'r.attempt_id', '=', 'a.id')
            ->where('a.booking_id', $booking->id)->where('a.state', 'confirmed')
            ->where('r.reference_kind', 'ratehawk_order_id')->value('r.reference_value');
        $policy = RoyalCancellationPolicy::forBooking($booking->id);
        $policy['message'] = match ($policy['type']) {
            'free_cancellation' => 'Free cancellation through the stated deadline, subject to confirmation.',
            'non_refundable' => 'The applicable terms indicate no refund. Cancellation requires confirmation.',
            'partial_refund' => 'Cancellation charges may apply. Contact Royal Vacation for the applicable terms.',
            default => 'Contact Royal Vacation to verify cancellation terms.',
        };
        return array_intersect_key($data, array_flip([
            'branding', 'booking_id', 'booking_no', 'booking_status', 'company_name', 'customer_name',
            'hotel_name', 'check_in', 'check_out', 'rooms_count', 'guests',
        ])) + [
            'hotel_address' => is_string($content['address'] ?? null) ? $content['address'] : null,
            'hotel_phone' => is_string($content['phone'] ?? null) ? $content['phone'] : null,
            'supplier_reference' => $reference,
            // These fields are not persisted by the current confirmation workflow.
            'hotel_confirmation_reference' => null, 'room_name' => null, 'board' => null,
            'cancellation' => $policy,
        ];
    }
}
