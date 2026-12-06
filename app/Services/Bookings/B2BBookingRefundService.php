<?php
namespace App\Services\Bookings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class B2BBookingRefundService {
 public function paid(object $b): ?int {
  if($b->channel!=='b2b'||!$b->company_id||trim($b->currency)!=='USD')return null;
  $r=DB::table('rt_financial_reservations')->where('booking_id',$b->id)->where('state','captured')->whereNull('credit_account_id')->first();
  $e=DB::table('rt_b2b_finance_entries')->where('company_id',$b->company_id)->where('type','wallet_booking_capture')->where('reference','booking:'.$b->id.':wallet:capture')->first();
  if(!$r||!$e||trim($r->currency)!=='USD'||(int)$e->amount_cents<=0||!DB::table('rt_financial_reservations')->where('id',$r->id)->whereRaw('amount * 100 = ?',[(int)$e->amount_cents])->exists())return null;
  return (int)$e->amount_cents;
 }
 public function refund(object $b,object $c): string {
  if($b->status!=='cancelled'||!$c->supplier_confirmed_at)throw new \LogicException('Supplier cancellation required');
  if(!$c->refund_approved_at || !$c->refund_approved_by || (int)$c->approved_refund_cents <= 0)throw new \LogicException('Royal refund approval required');
  DB::table('rt_companies')->where('id',$b->company_id)->lockForUpdate()->firstOrFail();
  $a=DB::table('rt_b2b_finance_accounts')->where('company_id',$b->company_id)->lockForUpdate()->firstOrFail();
  $paid=$this->paid($b);$n=(int)$c->approved_refund_cents;if($paid===null||$n>$paid||$paid!==(int)$c->paid_cents||trim($a->currency)!=='USD')throw new \LogicException('Capture mismatch');
  $ref='booking:'.$b->id.':wallet:refund';$old=DB::table('rt_b2b_finance_entries')->where('company_id',$b->company_id)->where('reference',$ref)->first();if($old){if((int)$old->amount_cents!==$n||$old->type!=='wallet_booking_refund')throw new \LogicException('Refund mismatch');return 'completed';}
  $balance=(int)$a->wallet_cents+$n;
  DB::table('rt_b2b_finance_accounts')->where('company_id',$b->company_id)->update(['wallet_cents'=>$balance,'updated_at'=>now()]);
  DB::table('rt_b2b_finance_entries')->insert(['id'=>(string)Str::uuid(),'company_id'=>$b->company_id,'type'=>'wallet_booking_refund','amount_cents'=>$n,'wallet_after_cents'=>$balance,'limit_after_cents'=>$a->credit_limit_cents,'used_after_cents'=>$a->credit_used_cents,'frozen_after'=>$a->credit_frozen,'reference'=>$ref,'reason'=>'Confirmed sandbox cancellation '.$b->id,'actor_id'=>$c->refund_approved_by,'created_at'=>now()]);return 'completed';
 }
}
