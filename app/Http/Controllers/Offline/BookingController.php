<?php

namespace App\Http\Controllers\Offline;

use App\Http\Controllers\Controller;
use App\Services\Offline\OfflineBooking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BookingController extends Controller
{
    public function submit(Request $r, OfflineBooking $service)
    {
        $d = $r->validate(['quote_token' => 'required|uuid', 'accepted_total_minor' => 'required|integer|min:1', 'accepted_policy_version' => 'required|integer|min:1',
            'payment_mode' => 'sometimes|string|in:pay_now,pay_later,bank_transfer',
            'customer_id' => 'required_without:customer|nullable|uuid|prohibits:customer', 'customer' => 'required_without:customer_id|nullable|array|prohibits:customer_id',
            'customer.first_name' => 'required_with:customer|string|max:100', 'customer.last_name' => 'required_with:customer|string|max:100',
            'customer.email' => 'nullable|email|max:254', 'customer.phone' => 'nullable|string|max:35',
            'contact_email' => 'required|email|max:254', 'contact_phone' => 'required|string|min:5|max:35',
            'special_requests' => 'nullable|string|max:256', 'guests' => 'required|array|min:1|max:144',
            'guests.*.first_name' => 'required|string|max:100', 'guests.*.last_name' => 'required|string|max:100',
            'guests.*.guest_type' => 'required|in:adult,child', 'guests.*.room_index' => 'required|integer|between:0,8',
            'guests.*.age' => 'required_if:guests.*.guest_type,child|nullable|integer|between:0,17',
            'guests.*.nationality_code' => 'nullable|string|size:2', 'guests.*.is_lead' => 'required|boolean']);
        $key = $r->header('Idempotency-Key');
        validator(['key' => $key], ['key' => 'required|string|min:16|max:100|regex:/\A[A-Za-z0-9_-]+\z/'])->validate();

        return response()->json(['data' => $service->submit($r->attributes->get('authenticated_company_id'), $r->user()->id, $d, $key)], 201)->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $r, string $booking, OfflineBooking $service)
    {
        $service->owned($booking, $r->attributes->get('authenticated_company_id'), $r->user()->id);

        return response()->json(['data' => $service->status($booking)])->header('Cache-Control', 'private, no-store');
    }

    public function index()
    {
        return view('admin.offline.bookings', ['rows' => DB::table('rt_offline_bookings as d')->join('rt_bookings as b', 'b.id', '=', 'd.booking_id')
            ->join('rt_companies as c', 'c.id', '=', 'b.company_id')->select('b.booking_no', 'c.legal_name as company_name', 'd.*')->orderByDesc('d.created_at')->paginate(25)]);
    }

    public function show(string $booking, OfflineBooking $service)
    {
        return view('admin.offline.booking', ['snapshot' => json_decode(DB::table('rt_offline_bookings')->where('booking_id', $booking)->value('snapshot') ?? 'null', true), 'state' => $service->status($booking),
            'company' => DB::table('rt_bookings as b')->join('rt_companies as c', 'c.id', '=', 'b.company_id')->where('b.id', $booking)->value('c.legal_name'),
            'guests' => DB::table('rt_booking_guests')->where('booking_id', $booking)->orderBy('room_index')->orderByDesc('is_lead')->get(),
            'history' => DB::table('rt_offline_events')->where('booking_id', $booking)->orderBy('created_at')->get()]);
    }

    public function decide(Request $r, string $booking, OfflineBooking $service)
    {
        $d = $r->validate(['action' => 'required|in:under_confirmation,confirm,reject,note', 'hotel_reference' => 'required_if:action,confirm|nullable|string|max:120',
            'reason' => 'required_if:action,reject,note|nullable|string|max:1000', 'hotel_terms_verified' => 'sometimes|accepted']);
        if (isset($d['hotel_terms_verified'])) {
            $d['hotel_terms_verified'] = true;
        }
        $service->decide($booking, $r->user()->id, $d);

        return back()->with('success', 'Decision recorded.');
    }

    public function cancellation(Request $r, string $booking, OfflineBooking $service)
    {
        $d = $r->validate(['action' => 'required|in:cancel_approve,cancel_reject,refund_retry', 'refund_minor' => 'required_if:action,cancel_approve|integer|min:0',
            'reason' => 'required|string|max:1000', 'evidence' => 'required_if:action,cancel_approve|nullable|string|max:2000']);
        $service->cancelDecision($booking, $r->user()->id, $d);

        return back()->with('success', 'Cancellation/refund decision recorded.');
    }

    public function release(Request $r, string $booking, OfflineBooking $service)
    {
        $d = $r->validate(['action' => 'required|in:released,unresolved', 'reason' => 'required|string|max:1000',
            'evidence' => 'required_if:action,released|nullable|string|max:2000']);
        $service->hotelRelease($booking, $r->user()->id, $d);

        return back()->with('success', $d['action'] === 'released' ? 'Hotel release recorded.' : 'Release kept open and Operations alerted.');
    }

    public function restock(Request $r, string $booking, OfflineBooking $service)
    {
        $d = $r->validate(['reason' => 'required|string|max:1000']);
        $service->cancelDecision($booking, $r->user()->id, $d + ['action' => 'restock']);

        return back()->with('success', 'Room nights restocked once.');
    }
}
