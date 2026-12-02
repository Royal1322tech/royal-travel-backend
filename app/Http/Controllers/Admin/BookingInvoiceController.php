<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Services\Bookings\BookingInvoiceReadService;
use Illuminate\Support\Facades\DB;
final class BookingInvoiceController extends Controller
{
    private function data(string $id,BookingInvoiceReadService $service): array {
        $b=DB::table('rt_bookings')->where('id',$id)->where('channel','b2b')->where('service_type','hotel')->whereNotNull('company_id')->first(); abort_unless($b,404); return $service->read($b);
    }
    public function show(string $id,BookingInvoiceReadService $service) {return response()->view('invoices.booking',['invoice'=>$this->data($id,$service)])->header('Cache-Control','private, no-store');}
    public function download(string $id,BookingInvoiceReadService $service) {return app(\App\Services\Bookings\BookingInvoicePdfService::class)->download($this->data($id,$service));}
}
