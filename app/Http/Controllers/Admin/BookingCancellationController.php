<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\Bookings\BookingCancellationService;
use App\Services\Bookings\RateHawkCancellation;
final class BookingCancellationController extends Controller {
 public function store(Request $r,string $id,BookingCancellationService $s){$d=$r->validate(['reason'=>'required|string|max:1000','preview_token'=>'required|string|size:64','accept_cancellation_terms'=>'accepted','accept_non_refundable'=>'sometimes|accepted']);$result=$s->submit($id,(int)$r->user()->getAuthIdentifier(),'admin',$d);return back()->with('notice','Cancellation: '.$result['status']);}
 public function refresh(string $id,RateHawkCancellation $s){$s->refresh($id);return back()->with('notice','Supplier policy retrieved');}

 public function decide(Request $request, string $id, string $cancellation, BookingCancellationService $service)
 {
     $data = $request->validate([
         'action' => 'required|in:approve,reject,recheck',
         'reason' => 'required_if:action,reject|nullable|string|max:1000',
     ]);
     if ($data['action'] === 'recheck') {
         $service->recheckCancellation($id, $cancellation, (int) $request->user()->getAuthIdentifier());
     } else {
         $service->decideCancellation($id, $cancellation, (int) $request->user()->getAuthIdentifier(), $data['action'] === 'approve', $data['reason'] ?? null);
     }

     $status = $service->latest($id)['status'];
     $notice = match ($status) {
         'awaiting_acceptance' => 'Cancellation terms changed. The customer needs to accept the updated terms.',
         'pending_supplier' => 'Cancellation is awaiting confirmation.',
         'manual_review' => 'Cancellation is still unconfirmed. Verify the outcome with the supplier before taking further action.',
         default => 'Cancellation status: '.str_replace('_', ' ', $status).'.',
     };

     return back()->with('notice', $notice);
 }

 public function refund(Request $request, string $id, string $cancellation, BookingCancellationService $service)
 {
     $data = $request->validate([
         'action' => 'required|in:approve_full,approve_partial,adjust,reject,note,retry,verify',
         'amount_cents' => 'required_if:action,approve_partial,adjust|nullable|integer|min:1|max:99999999999999',
         'reason' => 'required_if:action,adjust,reject,note,retry|nullable|string|max:1000',
     ]);
     if ($data['action'] === 'verify') {
         $service->verifyRefund($id, $cancellation, (int) $request->user()->getAuthIdentifier());
     } else {
         $service->decideRefund($id, $cancellation, (int) $request->user()->getAuthIdentifier(),
             $data['action'], isset($data['amount_cents']) ? (int) $data['amount_cents'] : null, $data['reason'] ?? null);
     }

     return back()->with('notice', 'Refund decision recorded.');
 }
}
