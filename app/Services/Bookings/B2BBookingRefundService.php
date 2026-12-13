<?php
namespace App\Services\Bookings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class B2BBookingRefundService {
 public const SELLING_PRICE_WORKFLOW = 3;

 public function paid(object $booking): ?int
 {
     if ($booking->channel !== 'b2b' || !$booking->company_id || trim($booking->currency) !== 'USD') {
         return null;
     }
     $capture = DB::table('rt_b2b_finance_entries')->where('company_id', $booking->company_id)
         ->where('type', 'wallet_booking_capture')->where('reference', "booking:{$booking->id}:wallet:capture")
         ->value('amount_cents');
     if ($capture === null || (int) $capture <= 0) {
         return null;
     }
     $reservation = DB::table('rt_financial_reservations as r')
         ->leftJoin('rt_balance_accounts as a', 'a.id', '=', 'r.balance_account_id')
         ->where('r.booking_id', $booking->id)->limit(2)
         ->get(['r.state', 'r.amount', 'r.currency', 'r.credit_account_id', 'a.company_id', 'a.currency as account_currency']);
     if ($reservation->count() !== 1) {
         return null;
     }
     $row = $reservation->first();
     $reserved = RoyalCancellationPolicy::money(['amount' => $row->amount, 'currency_code' => $row->currency], 'USD');
     if ($row->state !== 'captured' || $row->credit_account_id !== null || $row->company_id !== $booking->company_id
         || $row->account_currency !== 'USD' || $reserved !== (int) $capture) {
         return null;
     }
     return $reserved;
 }

 /** Compare supplier money to supplier cost and wallet money to its own capture and issued invoice. */
 public function automaticCapture(object $booking, object $request, ?int $charge, ?int $refund): ?int
 {
     $terms = json_decode($request->royal_policy_snapshot ?? 'null', true);
     if (!$booking->selling_price_wallet || (int) $request->workflow_version !== self::SELLING_PRICE_WORKFLOW || !$request->accepted_at
         || ($terms['type'] ?? null) !== 'free_cancellation' || ($terms['verified'] ?? false) !== true
         || $charge !== 0 || $refund === null || $refund <= 0) {
         return null;
     }
     $fullCost = DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id', $booking->id)
         ->where('currency', $booking->currency)->whereRaw('supplier_cost * 100 = ?', [$refund])->exists();
     if (!$fullCost) {
         return null;
     }
     $paid = $this->paid($booking);
     if ($paid === null || $paid !== (int) $request->paid_cents || bccomp($booking->approved_total, bcdiv((string) $paid, '100', 2), 6) !== 0) {
         return null;
     }
     $issued = DB::table('rt_invoices')->where('order_id', $booking->order_id)->where('company_id', $booking->company_id)
         ->where('invoice_no', 'INV-' . $booking->booking_no)->where('status', 'issued')->whereNotNull('issued_at')
         ->where('currency', $booking->currency)->whereRaw('total * 100 = ?', [$paid])->exists();
     return $issued ? $paid : null;
 }
 public function refund(object $b,object $c): string {
  if($b->status!=='cancelled'||!$c->supplier_confirmed_at)throw new \LogicException('Supplier cancellation required');
  if(!$c->refund_approved_at || (int)$c->approved_refund_cents <= 0 || (!$c->refund_approved_by && $this->automaticCapture($b, $c, $c->supplier_charge_cents, $c->supplier_refund_cents) !== (int) $c->approved_refund_cents))throw new \LogicException('Royal refund approval required');
  return $this->credit($b, (int)$c->approved_refund_cents, (int)$c->paid_cents, $c->refund_approved_by,
      $c->refund_approved_by ? 'Confirmed sandbox cancellation ' : 'Automatic free-cancellation refund ');
 }

 public function refundOffline(object $b, object $d): string {
  if (($b->source ?? null)!=='offline' || $b->status!=='cancelled' || $d->cancellation!=='approved'
      || !$d->refund_actor || !$d->refund_reason || $d->approved_refund_cents <= 0) {
      throw new \LogicException('Offline Royal refund approval required.');
  }
  $paid=$this->paid($b);
  if ($paid===null) throw new \LogicException('Verified capture required.');
  return $this->credit($b,(int)$d->approved_refund_cents,$paid,$d->refund_actor,'Approved offline cancellation ');
 }

 private function credit(object $b,int $n,int $expectedPaid,?int $actor,string $reason): string {
  DB::table('rt_companies')->where('id',$b->company_id)->lockForUpdate()->firstOrFail();
  $a=DB::table('rt_b2b_finance_accounts')->where('company_id',$b->company_id)->lockForUpdate()->firstOrFail();
  $paid=$this->paid($b);if($paid===null||$n>$paid||$paid!==$expectedPaid||trim($a->currency)!=='USD')throw new \LogicException('Capture mismatch');
  $ref='booking:'.$b->id.':wallet:refund';$old=DB::table('rt_b2b_finance_entries')->where('company_id',$b->company_id)->where('reference',$ref)->first();if($old){if((int)$old->amount_cents!==$n||$old->type!=='wallet_booking_refund')throw new \LogicException('Refund mismatch');return 'completed';}
  $balance=(int)$a->wallet_cents+$n;
  DB::table('rt_b2b_finance_accounts')->where('company_id',$b->company_id)->update(['wallet_cents'=>$balance,'updated_at'=>now()]);
  DB::table('rt_b2b_finance_entries')->insert(['id'=>(string)Str::uuid(),'company_id'=>$b->company_id,'type'=>'wallet_booking_refund','amount_cents'=>$n,'wallet_after_cents'=>$balance,'limit_after_cents'=>$a->credit_limit_cents,'used_after_cents'=>$a->credit_used_cents,'frozen_after'=>$a->credit_frozen,'reference'=>$ref,'reason'=>$reason.$b->id,'actor_id'=>$actor,'created_at'=>now()]);return 'completed';
 }
}
