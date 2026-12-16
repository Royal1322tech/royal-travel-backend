<?php
namespace App\Services\Bookings;

use App\Services\Hotels\RateHawkHotelContentService;
use Illuminate\Support\Facades\DB;

final class BookingInvoiceReadService
{
    public function read(object $b): array
    {
        app(Deferred\DeferredPayments::class)->assertDocumentsAllowed($b);
        abort_unless(in_array($b->status, ['confirmed','completed','cancelled'], true), 404, 'Invoice not available.');
        $invoice = DB::table('rt_invoices as i')->where('i.company_id',$b->company_id)
            ->where('i.order_id',$b->order_id)->where('i.invoice_no','INV-'.$b->booking_no)
            ->where('i.status','issued')->whereNotNull('i.issued_at')->first();
        abort_unless($invoice,404,'Invoice not issued.');
        $lines = DB::table('rt_invoice_lines')->where('invoice_id',$invoice->id)->get();
        abort_unless($lines->isNotEmpty() && $lines->every(fn($l)=>$l->booking_id===$b->id && trim($l->currency)===trim($invoice->currency)),409,'Invoice requires review.');
        $sum='0'; foreach($lines as $line) $sum=bcadd($sum,(string)$line->amount,6);
        abort_unless(bccomp($sum,(string)$invoice->total,6)===0,409,'Invoice requires review.');
        $hotel=DB::table('rt_hotel_booking_details as d')->leftJoin('rt_hotels as h','h.id','=','d.hotel_id')->where('d.booking_id',$b->id)->first(['h.name_en as hotel_name','d.hotel_name as stored_hotel_name','d.check_in','d.check_out','d.rooms_count']);
        // Name captured at draft time first; older bookings (null) use the existing lookup.
        $hotelName = $hotel?->stored_hotel_name ?? $hotel?->hotel_name;
        if ($hotelName === null) {
            $hid = DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $b->id)->value('hid');
            if (($b->source ?? null)!=='offline' && $hid !== null) {
                $hotelName = DB::table('rt_supplier_hotels as mapping')
                    ->join('rt_hotels as hotel', 'hotel.id', '=', 'mapping.hotel_id')
                    ->where('mapping.supplier_id', $b->supplier_id)
                    ->where('mapping.external_hotel_id', (string) $hid)
                    ->value('hotel.name_en');
                $hotelName ??= app(RateHawkHotelContentService::class)->cached($hid, 'en')['name'] ?? null;
            }
        }

        $guests = DB::table('rt_booking_guests')->where('booking_id', $b->id)
            ->orderBy('room_index')->orderByDesc('is_lead')->orderBy('first_name')->orderBy('last_name')
            ->get(['first_name', 'last_name', 'guest_type', 'room_index'])
            ->map(fn ($guest) => [
                'name' => trim($guest->first_name . ' ' . $guest->last_name),
                'type' => $guest->guest_type,
                'room' => $guest->room_index === null ? null : (int) $guest->room_index + 1,
            ])->all();
        $customer=DB::table('rt_customers')->where('id',$b->customer_id)->where('company_id',$b->company_id)->first(['first_name','last_name']);
        $company=DB::table('rt_companies')->where('id',$b->company_id)->value('legal_name');
        $brand = app(BookingDocumentBranding::class)->resolve($b->id);
        return [
            'branding' => ['company_name' => $brand['company_name'], 'logo_available' => $brand['logo_data_uri'] !== null],
            'invoice_id' => $invoice->id,
            'invoice_no' => $invoice->invoice_no,
            'issued_at' => $invoice->issued_at,
            'invoice_status' => $invoice->status,
            'booking_id' => $b->id,
            'booking_no' => $b->booking_no,
            'booking_status' => $b->status,
            'company_name' => $company,
            'customer_name' => $customer ? trim($customer->first_name.' '.$customer->last_name) : null,
            'hotel_name' => $hotelName,
            'guests' => $guests,
            'check_in' => $hotel?->check_in,
            'check_out' => $hotel?->check_out,
            'rooms_count' => $hotel?->rooms_count === null ? null : (int) $hotel->rooms_count,
            'nights' => $hotel?->check_in && $hotel?->check_out
                ? (int) \Carbon\Carbon::parse($hotel->check_in)->diffInDays(\Carbon\Carbon::parse($hotel->check_out))
                : null,
            'currency' => trim($invoice->currency),
            'total' => bcadd((string) $invoice->total, '0', 2),
            'items' => $lines->map(fn ($line) => [
                'description' => $line->description,
                'amount' => bcadd((string) $line->amount, '0', 2),
            ])->values()->all(),
            // No customer cancellation amounts are recorded by the current workflow.
            'cancellation' => $b->status === 'cancelled' ? [
                'status' => 'cancelled',
                'customer_refund_amount' => null,
                'customer_cancellation_charge' => null,
            ] : null,
        ];
    }
}
