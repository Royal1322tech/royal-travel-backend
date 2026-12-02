<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\Bookings\BookingCancellationService;
use App\Services\Bookings\RateHawkCancellation;
final class BookingCancellationController extends Controller {
 public function store(Request $r,string $id,BookingCancellationService $s){$d=$r->validate(['reason'=>'required|string|max:1000','preview_token'=>'required|string|size:64','accept_cancellation_terms'=>'accepted','accept_non_refundable'=>'sometimes|accepted']);$result=$s->submit($id,(int)$r->user()->getAuthIdentifier(),'admin',$d);return back()->with('notice','Cancellation: '.$result['status']);}
 public function refresh(string $id,RateHawkCancellation $s){$s->refresh($id);return back()->with('notice','Supplier policy retrieved');}
}
