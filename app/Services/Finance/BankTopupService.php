<?php
namespace App\Services\Finance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use App\Jobs\ResumeHotelAfterTopup;
final class BankTopupService {
 public static function enabled(): void {abort_unless(config('bank_topup.enabled') && !app()->environment('production') && config('services.ratehawk.environment')==='sandbox',403,'Mock bank transfer disabled.');}
 public function instructions(string $company,int $user,array $d): object {
  self::enabled();
  return DB::transaction(function() use($company,$user,$d){
   DB::table('rt_companies')->where('id',$company)->lockForUpdate()->firstOrFail();
   $q=DB::table('rt_wallet_topup_requests')->where('company_id',$company)->where('user_id',$user)->where('request_key',$d['request_key']);
   if($old=$q->first()){abort_unless((string)$old->bank_account_id===(string)$d['bank_account_id'] && $old->booking_id===($d['booking_id']??null) && (int)$old->amount_cents===(int)$d['amount_cents'],409,'Idempotency key reused.');return $old;}
   $bank=DB::table('rt_bank_accounts')->where('id',$d['bank_account_id'])->where('is_active',true)->where('currency','USD')->firstOrFail();
   $expiry=now()->addMinutes(30);
   if($id=$d['booking_id']??null){
    $b=DB::table('rt_bookings as b')->join('rt_orders as o','o.id','=','b.order_id')->where('b.id',$id)->where('b.company_id',$company)->where('o.company_id',$company)->where('o.created_by',$user)->where('b.channel','b2b')->where('b.service_type','hotel')->where('b.status','draft')->where('b.currency','USD')->select('b.*')->firstOrFail();
    $offer=DB::table('rt_ratehawk_booking_offer_contexts')->where('booking_id',$id)->where('environment','sandbox')->firstOrFail();
    $expiry=Carbon::parse($offer->prebook_verified_at)->addMinutes(10);abort_unless($expiry->isFuture(),410,'Prebook expired.');
    abort_unless($b->approved_total!==null && bccomp((string)$b->approved_total,'0',6)>0 && bccomp((string)$b->approved_total,bcdiv((string)$d['amount_cents'],'100',2),6)===0,422,'Transfer must match approved booking total.');
    abort_if(DB::table('rt_wallet_topup_requests')->where('booking_id',$id)->whereIn('status',['instructions','pending'])->where('expires_at','>',now())->exists(),409,'Existing transfer request.');
   }
   $id=(string)Str::uuid();DB::table('rt_wallet_topup_requests')->insert(['id'=>$id,'company_id'=>$company,'user_id'=>$user,'bank_account_id'=>$bank->id,'booking_id'=>$d['booking_id']??null,'amount_cents'=>$d['amount_cents'],'currency'=>'USD','reference'=>'WAL-REF-'.strtoupper(Str::random(16)),'request_key'=>$d['request_key'],'bank_snapshot'=>json_encode(['bank_name'=>$bank->bank_name,'account_name'=>$bank->account_name,'account_number'=>$bank->account_number,'iban'=>$bank->iban,'currency'=>'USD'],JSON_THROW_ON_ERROR),'status'=>'instructions','expires_at'=>$expiry,'created_at'=>now(),'updated_at'=>now()]);return DB::table('rt_wallet_topup_requests')->where('id',$id)->first();
  },3);
 }
 public function review(string $id,int $actor,bool $approve,?string $reason): void {
  self::enabled();
  DB::transaction(function()use($id,$actor,$approve,$reason){
   $r=DB::table('rt_wallet_topup_requests')->where('id',$id)->whereNull('workflow_version')->lockForUpdate()->firstOrFail();$target=$approve?'approved':'rejected';if($r->status===$target)return;abort_unless($r->status==='pending',409,'Request already reviewed or not submitted.');
   if($approve) app(B2BFinanceService::class)->apply($r->company_id,(string)$actor,['type'=>'wallet_topup','amount_cents'=>(int)$r->amount_cents,'reference'=>$r->reference,'reason'=>'Mock bank transfer '.$r->reference]);
   DB::table('rt_wallet_topup_requests')->where('id',$id)->update(['status'=>$target,'reviewed_by'=>$actor,'reviewed_at'=>now(),'rejection_reason'=>$approve?null:$reason,'confirmation_state'=>$approve&&$r->booking_id?'queued':null,'updated_at'=>now()]);
   if($approve&&$r->booking_id) ResumeHotelAfterTopup::dispatch($id)->afterCommit();
  },3);
 }
}
