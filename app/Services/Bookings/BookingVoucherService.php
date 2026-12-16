<?php

namespace App\Services\Bookings;

use App\Services\Hotels\RateHawkHotelContentService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class BookingVoucherService
{
    public function read(object $booking): array
    {
        app(Deferred\DeferredPayments::class)->assertDocumentsAllowed($booking);
        abort_unless(in_array($booking->status, ['confirmed', 'completed'], true), 404, 'Voucher unavailable.');
        $data = app(BookingInvoiceReadService::class)->read($booking);
        if (($booking->source ?? null)==='offline') {
            $offline=DB::table('rt_offline_bookings')->where('booking_id',$booking->id)->firstOrFail();
            $s=json_decode($offline->snapshot,true,flags:JSON_THROW_ON_ERROR);
            return array_intersect_key($data,array_flip(['branding','booking_id','booking_no','booking_status','company_name',
                'customer_name','hotel_name','check_in','check_out','rooms_count','guests'])) + [
                'hotel_address'=>$s['hotel_address'],'hotel_phone'=>$s['hotel_phone'],'supplier_reference'=>null,
                'hotel_confirmation_reference'=>$offline->hotel_reference,'room_name'=>$s['room_name'],
                'board'=>HotelRoomBoard::boardLabel($s['board'],null),
                'cancellation'=>self::cancellationTerms(app(\App\Services\Offline\OfflineBooking::class)->policy($booking->id))
                    + ['public_terms'=>$s['policy']['public_terms']??null],
            ];
        }
        $hid = DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $booking->id)->value('hid');
        $content = $hid ? app(RateHawkHotelContentService::class)->cached($hid, 'en') : null;
        $reference = DB::table('rt_supplier_booking_attempts as a')
            ->join('rt_supplier_external_refs as r', 'r.attempt_id', '=', 'a.id')
            ->where('a.booking_id', $booking->id)->where('a.state', 'confirmed')
            ->where('r.reference_kind', 'ratehawk_order_id')->value('r.reference_value');
        // Evaluated with the supplier cost, like the cancellation-policy API; only an allowlisted,
        // customer-safe summary leaves this service.
        $policy = self::cancellationTerms(app(BookingCancellationService::class)->documentPolicy($booking));
        $hotel = DB::table('rt_hotel_booking_details')->where('booking_id', $booking->id)
            ->first(['room_name', 'meal_code', 'meal_name']);
        return array_intersect_key($data, array_flip([
            'branding', 'booking_id', 'booking_no', 'booking_status', 'company_name', 'customer_name',
            'hotel_name', 'check_in', 'check_out', 'rooms_count', 'guests',
        ])) + [
            'hotel_address' => is_string($content['address'] ?? null) ? $content['address'] : null,
            'hotel_phone' => is_string($content['phone'] ?? null) ? $content['phone'] : null,
            'supplier_reference' => $reference,
            // The hotel-issued confirmation number is not fetched yet (separate follow-up).
            'hotel_confirmation_reference' => null,
            // Stored at draft time from the verified rate; NULL for bookings created before that.
            'room_name' => $hotel->room_name ?? null,
            'board' => HotelRoomBoard::boardLabel($hotel->meal_code ?? null, $hotel->meal_name ?? null),
            'cancellation' => $policy,
        ];
    }

    /**
     * One customer-facing cancellation line for the voucher PDF and the confirmation email.
     * Only the Royal deadline (supplier deadline - 48h, UTC) is ever shown, as a date, and only
     * while it is still in the future. No supplier deadline, cost or penalty is returned.
     */
    public static function cancellationTerms(array $policy): array
    {
        $type = is_string($policy['type'] ?? null) ? $policy['type'] : 'unavailable';
        $until = null;
        if ($type === 'free_cancellation' && is_string($policy['free_cancellation_until'] ?? null)) {
            $deadline = CarbonImmutable::parse($policy['free_cancellation_until'])->utc();
            $until = $deadline->isFuture() ? $deadline : null;
        }
        if ($type === 'free_cancellation' && $until === null) {
            $type = 'conditional';
        }

        return [
            'type' => $type,
            'is_refundable' => match ($type) {
                'free_cancellation', 'partial_refund' => true,
                'non_refundable' => false,
                default => null,
            },
            'free_cancellation_until' => $until?->toDateString(),
            'message' => match ($type) {
                'free_cancellation' => 'Free cancellation until ' . $until->format('j M Y'),
                'non_refundable' => 'This booking is non-refundable.',
                'partial_refund', 'conditional' => 'Cancellation charges apply. Contact Royal Vacation for details.',
                default => 'Contact Royal Vacation to verify cancellation terms.',
            },
        ];
    }
}
