<?php
namespace App\Services\Bookings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class BookingCancellationService {
 public function __construct(private RateHawkCancellation $supplier,private B2BBookingRefundService $wallet){}
 public function preview(object $b): array {
  $p=RoyalCancellationPolicy::forBooking($b->id);$paid=$this->wallet->paid($b);$refund=$paid===null||!$p['verified']?null:($p['is_refundable']?$paid:0);
  return $p+['booking_status'=>$b->status,'currency'=>'USD','paid_cents'=>$paid,'estimated_refund_cents'=>$refund,'can_request_cancellation'=>$b->status==='confirmed'&&$p['verified']&&$paid!==null,'preview_token'=>hash_hmac('sha256',json_encode([$b->id,$p,$paid,$refund]),(string)config('app.key'))];
 }
 public function submit(string $id,int $actor,string $source,array $d): array {
  $key=$this->supplier->partner($id);
  $c=DB::transaction(function()use($id,$actor,$source,$d){$b=DB::table('rt_bookings')->where('id',$id)->lockForUpdate()->firstOrFail();$old=DB::table('rt_cancellation_requests')->where('booking_id',$id)->latest('created_at')->first();if($old)return ['id'=>$old->id,'status'=>$old->status,'send'=>false];abort_unless($b->status==='confirmed'&&$b->service_type==='hotel',409);$p=$this->preview($b);abort_unless($p['verified'],409,'Policy unavailable');abort_unless(hash_equals($p['preview_token'],$d['preview_token']??''),409,'Preview changed; review again');abort_if(!$p['is_refundable']&&empty($d['accept_non_refundable']),409);abort_if($source==='website'&&!$p['can_request_cancellation'],409,'Payment requires manual review');$cid=(string)Str::uuid();DB::table('rt_cancellation_requests')->insert(['id'=>$cid,'booking_id'=>$id,'requested_by'=>$actor,'source'=>$source,'reason'=>$d['reason'],'status'=>'pending_supplier','currency'=>$b->currency,'royal_policy_snapshot'=>json_encode($p),'paid_cents'=>$p['paid_cents'],'refund_cents'=>$p['estimated_refund_cents'],'refund_status'=>'pending','sent_at'=>now(),'created_at'=>now()]);return ['id'=>$cid,'status'=>'pending_supplier','send'=>true];});
  if($c['send']){try{$r=$this->supplier->cancel($key);if(($r['status']??null)==='ok')$this->confirm($c['id'],$r['data']??[]); }catch(\Throwable $e){report($e);}}
  return (array)DB::table('rt_cancellation_requests')->where('id',$c['id'])->first(['id','status','refund_status','refund_cents']);
 }
 public function confirm(string $id,array $data): void {
  DB::transaction(function()use($id,$data){$c=DB::table('rt_cancellation_requests')->where('id',$id)->lockForUpdate()->firstOrFail();if($c->supplier_confirmed_at)return;$b=DB::table('rt_bookings')->where('id',$c->booking_id)->lockForUpdate()->firstOrFail();if(!in_array($b->status,['confirmed','cancelled'],true))throw new \LogicException('Unexpected booking status');$safe=array_intersect_key($data,array_flip(['amount_payable','amount_refunded','amount_sell']));DB::table('rt_bookings')->where('id',$b->id)->update(['status'=>'cancelled','updated_at'=>now(),'version'=>$b->version+1]);app(\App\Services\Loyalty\B2BLoyaltyService::class)->settle($b->id);DB::table('rt_cancellation_requests')->where('id',$id)->update(['status'=>'cancelled','supplier_confirmed_at'=>now(),'completed_at'=>now(),'supplier_result'=>json_encode($safe)]);});$this->settle($id);
 }
 public function settle(string $id): void {abort_unless(config('services.ratehawk.environment')==='sandbox' && config('services.ratehawk.allow_sandbox_finish'),409);DB::transaction(function()use($id){$c=DB::table('rt_cancellation_requests')->where('id',$id)->lockForUpdate()->firstOrFail();if(!$c->supplier_confirmed_at||$c->refund_status!=='pending')return;$b=DB::table('rt_bookings')->where('id',$c->booking_id)->lockForUpdate()->firstOrFail();$s=$this->wallet->refund($b,$c);DB::table('rt_cancellation_requests')->where('id',$id)->update(['refund_status'=>$s]);});}
 public function reconcile(object $c): void {if($c->supplier_confirmed_at){$this->settle($c->id);return;}$o=$this->supplier->info($this->supplier->partner($c->booking_id));if(($o['status']??null)==='cancelled')$this->confirm($c->id,$o);}
}
