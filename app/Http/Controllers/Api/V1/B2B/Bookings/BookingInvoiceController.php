<?php
namespace App\Http\Controllers\Api\V1\B2B\Bookings;
use App\Http\Controllers\Controller;
use App\Services\Bookings\BookingInvoiceReadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class BookingInvoiceController extends Controller
{
    private function data(Request $r,string $booking,BookingInvoiceReadService $service): array {
        $company=$r->attributes->get('authenticated_company_id');
        abort_unless(is_string($company)&&Str::isUuid($company),403);
        $b=DB::table('rt_bookings as b')->join('rt_orders as o','o.id','=','b.order_id')->where('b.id',$booking)->where('b.company_id',$company)->where('o.company_id',$company)->where('b.channel','b2b')->where('b.service_type','hotel')->where('o.created_by',$r->user()->getAuthIdentifier())->select('b.*')->first();
        abort_unless($b,404); return $service->read($b);
    }
    public function voucher(Request $r, string $booking, BookingInvoiceReadService $service)
    {
        $this->data($r, $booking, $service);
        $row = DB::table('rt_bookings')->where('id', $booking)->firstOrFail();
        $data = app(\App\Services\Bookings\BookingVoucherService::class)->read($row);
        if (!$r->routeIs('b2b.voucher.download')) {
            return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
        }
        $pdf = app(\App\Services\Bookings\BookingInvoicePdfService::class)->renderDocument('invoices.voucher', $data);
        $name = preg_replace('/[^A-Za-z0-9_-]/', '_', $data['booking_no']);
        return response($pdf, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Voucher-' . $name . '.pdf"', 'Cache-Control' => 'private, no-store']);
    }
    public function show(Request $r,string $booking,BookingInvoiceReadService $service) {return response()->json(['data'=>$this->data($r,$booking,$service)])->header('Cache-Control','private, no-store');}
    public function download(Request $r,string $booking,BookingInvoiceReadService $service) {return app(\App\Services\Bookings\BookingInvoicePdfService::class)->download($this->data($r,$booking,$service));}
}
