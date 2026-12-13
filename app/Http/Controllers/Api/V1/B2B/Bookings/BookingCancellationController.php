<?php
namespace App\Http\Controllers\Api\V1\B2B\Bookings;
use App\Http\Controllers\Controller;
use App\Services\Bookings\BookingCancellationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class BookingCancellationController extends Controller {
 private function booking(Request $r,string $id) {
  $company=$r->attributes->get('authenticated_company_id'); abort_unless(is_string($company)&&Str::isUuid($company),403);
  $b=DB::table('rt_bookings as b')->join('rt_orders as o','o.id','=','b.order_id')->where('b.id',$id)->where('b.company_id',$company)->where('b.channel','b2b')->where('b.service_type','hotel')->where('o.created_by',$r->user()->getAuthIdentifier())->select('b.*')->first(); abort_unless($b,404); return $b;
 }
 public function policy(Request $r,string $booking) { $b=$this->booking($r,$booking); return response()->json(['data'=>app(\App\Services\Bookings\BookingCancellationService::class)->preview($b)])->header('Cache-Control','no-store'); }
 public function preview(Request $r,string $booking,BookingCancellationService $service) {
  $b=$this->booking($r,$booking);
  return response()->json(['data'=>$service->refreshPreview($b->id)])->header('Cache-Control','no-store');
 }
 public function status(Request $r,string $booking) { $b=$this->booking($r,$booking); return response()->json(['data'=>($b->source ?? null)==='offline' ? app(\App\Services\Offline\OfflineBooking::class)->status($b->id) : app(BookingCancellationService::class)->latest($b->id)])->header('Cache-Control','no-store'); }
 public function store(Request $r,string $booking) { $b=$this->booking($r,$booking);
 if (($b->source ?? null)==='offline') {
  $d=$r->validate(['reason'=>'required|string|max:1000','preview_token'=>'nullable|string|size:64','accept_cancellation_terms'=>'sometimes|boolean']);
  return response()->json(['data'=>app(\App\Services\Offline\OfflineBooking::class)->cancel($b->id,$r->user()->id,$d['reason'],(bool)($d['accept_cancellation_terms']??false),$d['preview_token']??null)],202);
 }
 $d=$r->validate(['reason'=>'required|string|max:1000','preview_token'=>'required|string|size:64','accept_cancellation_terms'=>'accepted','accept_non_refundable'=>'sometimes|accepted']); return response()->json(['data'=>app(\App\Services\Bookings\BookingCancellationService::class)->submit($b->id,$r->user()->getAuthIdentifier(),'website',$d)],202); }
}
